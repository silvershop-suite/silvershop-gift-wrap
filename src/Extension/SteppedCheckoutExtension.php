<?php

declare(strict_types=1);

namespace SilverShop\GiftWrap\Extension;

use SilverShop\Cart\ShoppingCart;
use SilverShop\Checkout\CheckoutComponentConfig;
use SilverShop\Forms\CheckoutForm;
use SilverShop\GiftWrap\Checkout\GiftOptionsCheckoutComponent;
use SilverShop\Model\Order;
use SilverShop\Page\CheckoutPage;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Extension;
use SilverStripe\Forms\Form;

/**
 * The gift options in core's stepped checkout. The one-page checkout gets them from the component itself (see
 * _config/gift-wrap.yml).
 *
 * They go on a step before the summary, so the wrap fee is in the totals before the customer orders: the delivery
 * step of silvershop/shipping when the shop has one, else the delivery address step. On a step built from
 * checkout components the gift component joins the form's config, so core validates it with the step. The contact
 * step saves with that config; core's address step saves with one of its own, so the gift options are saved here
 * when core has written the address ({@see GiftOrderExtension::onSetShippingAddress()}). On the delivery step the
 * fields are added to the form and saved with the shipping method.
 *
 * @extends Extension<\SilverShop\Page\CheckoutPageController>
 */
class SteppedCheckoutExtension extends Extension
{
    use Configurable;

    /**
     * The step that shows the gift options: 'auto' (the delivery step when configured, else 'shippingaddress'), a
     * step name ('contactdetails', 'shippingaddress', 'shippingmethod'), or '' for none.
     */
    private static string $step = 'auto';

    /**
     * The address step forms built in this request whose gift options still have to be saved, by order ID.
     *
     * @var array<int, CheckoutForm>
     */
    protected static array $pending = [];

    public function updateContactDetailsForm(Form $form): void
    {
        $this->addToCheckoutForm($form, 'contactdetails');
    }

    public function updateShippingAddressForm(Form $form): void
    {
        $this->addToCheckoutForm($form, 'shippingaddress');
    }

    /**
     * The delivery step of silvershop/shipping: a plain form, so the fields are added and filled here.
     */
    public function updateShippingMethodForm(Form $form): void
    {
        $order = ShoppingCart::curr();
        if ($this->step() !== 'shippingmethod' || !$order instanceof Order) {
            return;
        }
        $component = GiftOptionsCheckoutComponent::create();
        foreach ($component->getFormFields($order) as $field) {
            $form->Fields()->push($field);
        }
        $form->loadDataFrom($component->getData($order));
    }

    /**
     * Save the gift options with the shipping method. A refused value stops the step: the form shows the error.
     *
     * @param mixed $data form data (array)
     * @param mixed $form the submitting form
     */
    public function onSetShippingMethod(Order $order, $data = null, $form = null): void
    {
        if ($this->step() !== 'shippingmethod' || !is_array($data)) {
            return;
        }
        $component = GiftOptionsCheckoutComponent::create();
        $component->validateData($order, $data);
        $component->setData($order, $data);
    }

    private function addToCheckoutForm(Form $form, string $step): void
    {
        if ($this->step() !== $step || !$form instanceof CheckoutForm) {
            return;
        }
        $config = $form->getConfig();
        if ($config->getComponentByType(GiftOptionsCheckoutComponent::class) !== null) {
            return;
        }
        $known = $config->getComponents()->count();
        $config->addComponent(GiftOptionsCheckoutComponent::create());

        $data = [];
        foreach (array_slice($config->getComponents()->toArray(), $known) as $component) {
            foreach ($component->getFormFields($config->getOrder()) as $field) {
                $form->Fields()->push($field);
            }
            $data += $component->getData($config->getOrder());
        }
        $form->loadDataFrom($data, Form::MERGE_IGNORE_FALSEISH);
        if ($step === 'shippingaddress') {
            self::$pending[(int) $config->getOrder()->ID] = $form;
        }

        // After a refused submit core restores the posted values while building the form, before these fields
        // existed: restore them for these fields too.
        $request = $form->getController()?->getRequest();
        $posted = $request?->getSession()->get(sprintf('FormInfo.%s.data', $form->FormName()));
        if (is_array($posted)) {
            $form->loadDataFrom(array_intersect_key($posted, $data), Form::MERGE_IGNORE_FALSEISH);
        }
    }

    /**
     * Save the gift options of the address step that was just submitted (they passed validation with the address).
     * Runs once per form; nothing to do for an order without one.
     */
    public static function saveWithAddress(Order $order): void
    {
        $form = self::$pending[(int) $order->ID] ?? null;
        if ($form === null) {
            return;
        }
        unset(self::$pending[(int) $order->ID]);

        $config = CheckoutComponentConfig::create($order);
        $config->addComponent(GiftOptionsCheckoutComponent::create());
        $config->setData($form->getData());
    }

    private function step(): string
    {
        $step = (string) static::config()->get('step');
        if ($step !== 'auto') {
            return $step;
        }
        $steps = array_keys((array) CheckoutPage::config()->get('steps'));

        return in_array('shippingmethod', $steps, true) ? 'shippingmethod' : 'shippingaddress';
    }
}
