<?php

declare(strict_types=1);

namespace SilverShop\GiftWrap\Extension;

use SilverShop\GiftWrap\Model\GiftWrapOption;
use SilverShop\Model\Order;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Extension;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\HeaderField;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\ORM\FieldType\DBHTMLText;

/**
 * Order-level gift options: the opt-in "this is a gift" flag, the gift message (plus optional From / To names)
 * and the chosen paid gift-wrap option. Mirrors how core keeps {@see Order::$db Notes} directly on the Order, so
 * the data surfaces on the confirmation, the receipt email and (once a hook exists) the packing slip with no
 * extra storage. Per-item gift options are a later slice on the base OrderItem.
 *
 * @property bool $IsGift
 * @property ?string $GiftMessage
 * @property ?string $GiftFrom
 * @property ?string $GiftTo
 * @property int $GiftWrapOptionID
 * @method GiftWrapOption GiftWrapOption()
 * @extends Extension<Order>
 */
class GiftOrderExtension extends Extension
{
    use Configurable;

    /** Maximum gift-message length (characters). */
    private static int $max_message_length = 500;

    /** Offer the optional From / To name fields in the checkout block. */
    private static bool $enable_from_to = false;

    /** Require a non-empty gift message when "this is a gift" is ticked. */
    private static bool $require_message_when_gift = false;

    private static array $db = [
        'IsGift' => 'Boolean',
        'GiftMessage' => 'Text',
        'GiftFrom' => 'Varchar(100)',
        'GiftTo' => 'Varchar(100)',
    ];

    private static array $has_one = [
        'GiftWrapOption' => GiftWrapOption::class,
    ];

    /**
     * True when the order is flagged as a gift AND an active, paid-or-free wrap option is chosen. The single
     * source of truth the modifier and the templates read.
     */
    public function IsGiftWrapped(): bool
    {
        if (!$this->getOwner()->IsGift) {
            return false;
        }

        $option = $this->getOwner()->GiftWrapOption();

        return $option->exists() && (bool) $option->Active;
    }

    /** The price of the chosen wrap option, or 0.0 when the order is not gift-wrapped. */
    public function GiftWrapFee(): float
    {
        if (!$this->IsGiftWrapped()) {
            return 0.0;
        }

        return (float) $this->getOwner()->GiftWrapOption()->Price;
    }

    /**
     * The chosen wrapping in words, for the order totals and the gift block: "Gift wrapping (Deluxe)". An option whose
     * own name already says so is shown by that name alone, so the words aren't there twice.
     */
    public function GiftWrapLabel(): string
    {
        $label = _t(self::class . '.GiftWrap', 'Gift wrapping');
        $name = $this->IsGiftWrapped() ? trim((string) $this->getOwner()->GiftWrapOption()->Title) : '';
        if ($name === '') {
            return $label;
        }

        return mb_stripos($name, $label) !== false ? $name : sprintf('%s (%s)', $label, $name);
    }

    /** The gift message with the customer's line breaks preserved and HTML-escaped, safe for template output. */
    public function NiceGiftMessage(): DBHTMLText
    {
        $field = DBHTMLText::create('NiceGiftMessage');
        $message = (string) $this->getOwner()->GiftMessage;
        $field->setValue(nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8')));

        return $field;
    }

    /** Whether this order carries any gift detail worth surfacing (message, names or a chosen wrap). */
    public function HasGiftDetails(): bool
    {
        $owner = $this->getOwner();

        return (bool) $owner->IsGift
            && ((string) $owner->GiftMessage !== ''
                || (string) $owner->GiftFrom !== ''
                || (string) $owner->GiftTo !== ''
                || $this->IsGiftWrapped());
    }

    /**
     * Surface a read-only "Gift" panel on the order's Main tab (only for orders actually flagged as gifts), via
     * core's updateCMSFields extend hook on {@see Order::getCMSFields()}.
     */
    public function updateCMSFields(FieldList $fields): void
    {
        $owner = $this->getOwner();
        if (!$owner->isInDB() || !$owner->IsGift) {
            return;
        }

        $wrapTitle = $this->IsGiftWrapped()
            ? (string) $owner->GiftWrapOption()->Title
            : _t(self::class . '.None', 'None');

        // The panel is only rendered for gift orders (guarded above), so the header alone states "this is a gift".
        $fields->addFieldsToTab('Root.Main', [
            HeaderField::create('GiftHeader', _t(self::class . '.GiftHeader', 'Gift'), 3),
            ReadonlyField::create(
                'GiftMessageReadonly',
                _t(self::class . '.GiftMessage', 'Gift message'),
                (string) $owner->GiftMessage
            ),
            ReadonlyField::create(
                'GiftFromReadonly',
                _t(self::class . '.GiftFrom', 'From'),
                (string) $owner->GiftFrom
            ),
            ReadonlyField::create(
                'GiftToReadonly',
                _t(self::class . '.GiftTo', 'To'),
                (string) $owner->GiftTo
            ),
            ReadonlyField::create(
                'GiftWrapReadonly',
                _t(self::class . '.GiftWrap', 'Gift wrapping'),
                $wrapTitle
            ),
        ]);
    }
}
