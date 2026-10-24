<?php

declare(strict_types=1);

namespace SilverShop\GiftWrap\Model\Modifiers;

use SilverShop\Model\Modifiers\OrderModifier;

/**
 * The paid gift-wrap fee as a standard chargeable {@see OrderModifier}.
 *
 * Copies the optional-modifier idiom from silvershop/discounts' OrderDiscountModifier: it does NOT override
 * {@see OrderModifier::required()} (so it inherits true -> is always created and participates in the pipeline),
 * computes its Amount in {@see value()}, and hides its own line when there is nothing to charge via
 * {@see ShowInTable()} -> Amount > 0. No force-create dance, no spurious zero line.
 *
 * It reads the chosen option straight off the order ({@see \SilverShop\GiftWrap\Extension\GiftOrderExtension}),
 * so the modifier itself carries no state beyond core's Amount. Untaxed by default, like shipping: core's
 * FlatTax taxes item lines only. Registered before Tax in Order.modifiers (see _config/gift-wrap.yml).
 */
class GiftWrapModifier extends OrderModifier
{
    private static string $table_name = 'SilverShop_GiftWrapModifier';

    private static string $singular_name = 'Gift wrapping';

    private static string $plural_name = 'Gift wrapping';

    public function value($incoming): int|float
    {
        $order = $this->Order();
        if (!$order || !$order->exists() || !$order->IsGiftWrapped()) {
            return 0;
        }

        return (float) $order->GiftWrapFee();
    }

    public function getTableTitle(): string
    {
        $base = _t(self::class . '.TableTitle', 'Gift wrapping');

        $order = $this->Order();
        if ($order && $order->exists() && $order->IsGiftWrapped()) {
            $title = (string) $order->GiftWrapOption()->Title;
            if ($title !== '') {
                return $base . ' — ' . $title;
            }
        }

        return $base;
    }

    public function ShowInTable(): bool
    {
        return (float) $this->Amount > 0;
    }
}
