<?php

declare(strict_types=1);

namespace SilverShop\GiftWrap\Tests\Extension;

use SilverShop\Cart\ShoppingCart;
use SilverShop\Checkout\CheckoutComponentConfig;
use SilverShop\Checkout\Component\ShippingAddress;
use SilverShop\Forms\CheckoutForm;
use SilverShop\GiftWrap\Extension\GiftOrderExtension;
use SilverShop\GiftWrap\Extension\SteppedCheckoutExtension;
use SilverShop\GiftWrap\Model\GiftWrapOption;
use SilverShop\Model\Order;
use SilverShop\Page\CheckoutPage;
use SilverShop\Page\CheckoutPageController;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\Session;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;

/**
 * The gift options in the stepped checkout: on the delivery step when the shop has one, else on the delivery address
 * step, so the wrap fee shows in the totals before ordering.
 */
class SteppedCheckoutExtensionTest extends SapphireTest
{
    protected $usesDatabase = true;

    private const GIFT = 'SilverShop-GiftWrap-Checkout-GiftOptionsCheckoutComponent_';

    private CheckoutPageController $controller;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->order = Order::create(['Status' => 'Cart']);
        $this->order->write();
        ShoppingCart::singleton()->setCurrent($this->order);

        $request = new HTTPRequest('GET', '/checkout');
        $request->setSession(new Session([]));
        $this->controller = CheckoutPageController::create();
        $this->controller->setRequest($request);
    }

    public function testWithoutADeliveryStepTheAddressStepAsksAndSaves(): void
    {
        $this->steps(['contactdetails', 'shippingaddress', 'summary']);
        $wrap = GiftWrapOption::create(['Title' => 'Paper', 'Price' => 2.5, 'Active' => 1]);
        $wrap->write();

        $form = $this->addressForm();
        $names = array_keys($form->Fields()->dataFields());
        $this->assertContains(self::GIFT . 'IsGift', $names);
        $this->assertContains(self::GIFT . 'GiftWrapOptionID', $names);

        $form->loadDataFrom([
            'SilverShop-Checkout-Component-ShippingAddress_Address' => 'Damrak 1',
            'SilverShop-Checkout-Component-ShippingAddress_City' => 'Amsterdam',
            'SilverShop-Checkout-Component-ShippingAddress_PostalCode' => '1012 LG',
            'SilverShop-Checkout-Component-ShippingAddress_State' => 'NH',
            'SilverShop-Checkout-Component-ShippingAddress_Country' => 'NL',
            self::GIFT . 'IsGift' => 1,
            self::GIFT . 'GiftMessage' => 'Happy birthday',
            self::GIFT . 'GiftWrapOptionID' => $wrap->ID,
        ]);
        // As core's address step saves: with a config of its own that only knows the address.
        $config = CheckoutComponentConfig::create($this->order);
        $config->addComponent(ShippingAddress::create());
        $config->setData($form->getData());

        $order = Order::get()->byID($this->order->ID);
        $this->assertTrue((bool) $order->IsGift);
        $this->assertSame('Happy birthday', (string) $order->GiftMessage);
        $this->assertSame($wrap->ID, (int) $order->GiftWrapOptionID);
    }

    public function testWithADeliveryStepTheOptionsGoThere(): void
    {
        $this->steps(['contactdetails', 'shippingaddress', 'shippingmethod', 'summary']);

        $address = array_keys($this->addressForm()->Fields()->dataFields());
        $this->assertNotContains(self::GIFT . 'IsGift', $address);

        $form = Form::create($this->controller, 'ShippingMethodForm', FieldList::create(), FieldList::create());
        $this->controller->extend('updateShippingMethodForm', $form);
        $this->assertNotNull($form->Fields()->dataFieldByName('IsGift'));

        $data = ['IsGift' => 1, 'GiftMessage' => 'Enjoy'];
        $this->controller->extend('onSetShippingMethod', $this->order, $data);
        $this->assertSame('Enjoy', (string) Order::get()->byID($this->order->ID)->GiftMessage);
    }

    public function testATooLongMessageStopsTheDeliveryStepOnTheMessageField(): void
    {
        $this->steps(['shippingaddress', 'shippingmethod', 'summary']);
        Config::modify()->set(GiftOrderExtension::class, 'max_message_length', 5);

        try {
            $data = ['IsGift' => 1, 'GiftMessage' => 'Too long'];
            $this->controller->extend('onSetShippingMethod', $this->order, $data);
            $this->fail('a too long message is refused');
        } catch (ValidationException $exception) {
            $this->assertSame(['GiftMessage'], array_column($exception->getResult()->getMessages(), 'fieldName'));
        }
    }

    public function testNoStepLeavesTheCheckoutAlone(): void
    {
        $this->steps(['shippingaddress', 'summary']);
        Config::modify()->set(SteppedCheckoutExtension::class, 'step', '');

        $this->assertNotContains(self::GIFT . 'IsGift', array_keys($this->addressForm()->Fields()->dataFields()));
    }

    /**
     * @param array<int, string> $steps
     */
    private function steps(array $steps): void
    {
        Config::modify()->set(CheckoutPage::class, 'steps', array_fill_keys($steps, 'unused'));
    }

    private function addressForm(): CheckoutForm
    {
        $config = CheckoutComponentConfig::create($this->order);
        $config->addComponent(ShippingAddress::create());
        $form = CheckoutForm::create($this->controller, 'ShippingAddressForm', $config);
        $this->controller->extend('updateShippingAddressForm', $form);

        return $form;
    }
}
