<?php

declare(strict_types=1);

namespace SilverShop\GiftWrap\Checkout;

use SilverShop\Checkout\Component\CheckoutComponent;
use SilverShop\GiftWrap\Extension\GiftOrderExtension;
use SilverShop\GiftWrap\Model\GiftWrapOption;
use SilverShop\Model\Order;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\TextareaField;
use SilverStripe\Forms\TextField;

/**
 * The checkout "gift options" block: an opt-in "this is a gift" checkbox, a gift message, optional From / To name
 * fields, and a paid gift-wrap picker built from the active {@see GiftWrapOption}s. Mirrors core's Notes
 * component (writes its fields straight onto the Order and calls write()).
 *
 * Wired into single-page checkout with a composable Injector `calls: addComponent` entry (see
 * _config/gift-wrap.yml), so it coexists with other modules' checkout tweaks rather than clobbering them. Also
 * exposed as an Injectable service so a stepped-checkout shop can slot it into a custom CheckoutStep.
 */
class GiftOptionsCheckoutComponent extends CheckoutComponent
{
    /**
     * The longest From / To name: the size of the `GiftFrom` and `GiftTo` columns.
     */
    private const NAME_MAX_LENGTH = 100;

    public function getFormFields(Order $order): FieldList
    {
        $fields = FieldList::create(
            CheckboxField::create('IsGift', _t(self::class . '.IsGift', 'This is a gift')),
            TextareaField::create('GiftMessage', _t(self::class . '.GiftMessage', 'Gift message'))
                ->setDescription(_t(self::class . '.GiftMessageDesc', 'Printed on the gift note. Optional.'))
        );

        if ((bool) GiftOrderExtension::config()->get('enable_from_to')) {
            $fields->push(TextField::create('GiftFrom', _t(self::class . '.GiftFrom', 'From'))
                ->setMaxLength(self::NAME_MAX_LENGTH));
            $fields->push(TextField::create('GiftTo', _t(self::class . '.GiftTo', 'To'))
                ->setMaxLength(self::NAME_MAX_LENGTH));
        }

        $options = $this->wrapOptions();
        if ($options !== []) {
            $source = [0 => _t(self::class . '.NoWrap', 'No gift wrapping')] + $options;
            $fields->push(
                DropdownField::create('GiftWrapOptionID', _t(self::class . '.GiftWrap', 'Gift wrapping'), $source)
            );
        }
        $fields->push(LiteralField::create('GiftOptionsScript', $this->toggleScript()));

        return $fields;
    }

    /**
     * Shows the message, wrapping and From / To fields only while "This is a gift" is ticked. Without script they
     * are always shown (the server ignores them for an order that isn't a gift). Keyed on the field names, so it
     * works with and without a component namespace.
     */
    private function toggleScript(): string
    {
        return <<<'HTML'
<script>
(function () {
    if (window.__shopGiftToggle) { return; }
    window.__shopGiftToggle = true;
    var names = ['GiftMessage', 'GiftWrapOptionID', 'GiftFrom', 'GiftTo'];

    function holder(el) { return el.closest('.field') || el.parentElement; }

    function wire(checkbox) {
        var form = checkbox.form || checkbox.closest('form');
        if (!form) { return; }
        var fields = names.map(function (name) {
            return form.querySelector('[name="' + name + '"], [name$="_' + name + '"]');
        }).filter(Boolean);

        function sync() {
            fields.forEach(function (field) {
                var box = holder(field);
                if (box) { box.style.display = checkbox.checked ? '' : 'none'; }
            });
            checkbox.setAttribute('aria-expanded', checkbox.checked ? 'true' : 'false');
        }

        checkbox.addEventListener('change', sync);
        sync();
    }

    function init() {
        document.querySelectorAll('[name="IsGift"], [name$="_IsGift"]').forEach(wire);
    }

    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); }
    else { init(); }
})();
</script>
HTML;
    }

    public function validateData(Order $order, array $data): bool
    {
        $result = ValidationResult::create();

        if (!empty($data['IsGift'])) {
            $message = isset($data['GiftMessage']) ? trim((string) $data['GiftMessage']) : '';
            $max = (int) GiftOrderExtension::config()->get('max_message_length');

            if ($max > 0 && mb_strlen($message) > $max) {
                $result->addFieldError('GiftMessage', _t(
                    self::class . '.MessageTooLong',
                    'Please keep the gift message to {max} characters or fewer.',
                    ['max' => $max]
                ));
            }

            // The columns hold 100 characters: a longer name would stop the checkout with a server error.
            if ((bool) GiftOrderExtension::config()->get('enable_from_to')) {
                foreach (['GiftFrom', 'GiftTo'] as $name) {
                    if (mb_strlen(trim((string) ($data[$name] ?? ''))) > self::NAME_MAX_LENGTH) {
                        $result->addFieldError($name, _t(
                            self::class . '.NameTooLong',
                            'Please keep this to {max} characters or fewer.',
                            ['max' => self::NAME_MAX_LENGTH]
                        ));
                    }
                }
            }

            if ((bool) GiftOrderExtension::config()->get('require_message_when_gift') && $message === '') {
                $result->addFieldError(
                    'GiftMessage',
                    _t(self::class . '.MessageRequired', 'Please enter a gift message.')
                );
            }
        }

        if (!$result->isValid()) {
            throw ValidationException::create($result);
        }

        return true;
    }

    public function getData(Order $order): array
    {
        return [
            'IsGift' => (bool) $order->IsGift,
            'GiftMessage' => $order->GiftMessage,
            'GiftFrom' => $order->GiftFrom,
            'GiftTo' => $order->GiftTo,
            'GiftWrapOptionID' => (int) $order->GiftWrapOptionID,
        ];
    }

    public function setData(Order $order, array $data): Order
    {
        $isGift = !empty($data['IsGift']);
        $order->IsGift = $isGift;

        if (!$isGift) {
            // Box unticked: clear any previously captured gift data so a toggled-off order carries nothing.
            $order->GiftMessage = null;
            $order->GiftFrom = null;
            $order->GiftTo = null;
            $order->GiftWrapOptionID = 0;
            $order->write();

            return $order;
        }

        if (array_key_exists('GiftMessage', $data)) {
            $order->GiftMessage = (string) $data['GiftMessage'];
        }
        if (array_key_exists('GiftFrom', $data)) {
            $order->GiftFrom = (string) $data['GiftFrom'];
        }
        if (array_key_exists('GiftTo', $data)) {
            $order->GiftTo = (string) $data['GiftTo'];
        }
        if (array_key_exists('GiftWrapOptionID', $data)) {
            $order->GiftWrapOptionID = $this->validOptionID((int) $data['GiftWrapOptionID']);
        }

        $order->write();

        return $order;
    }

    /**
     * The active wrap options as an ID => "Name (+price)" map for the picker.
     *
     * @return array<int, string>
     */
    private function wrapOptions(): array
    {
        $map = [];
        foreach (GiftWrapOption::available() as $option) {
            $label = (string) $option->Title;
            if ((float) $option->Price > 0) {
                $label .= ' (+' . $option->dbObject('Price')->Nice() . ')';
            }
            $map[(int) $option->ID] = $label;
        }

        return $map;
    }

    /** Only allow an active option's ID to be stored; anything else (0, stale, inactive) clears the wrap. */
    private function validOptionID(int $id): int
    {
        if ($id <= 0) {
            return 0;
        }

        $option = GiftWrapOption::available()->byID($id);

        return $option instanceof GiftWrapOption ? (int) $option->ID : 0;
    }
}
