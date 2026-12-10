<?php

declare(strict_types=1);

namespace SilverShop\GiftWrap\Tests\Model;

use SilverShop\Cart\OrderTotalCalculator;
use SilverShop\GiftWrap\Model\GiftWrapOption;
use SilverShop\GiftWrap\Model\Modifiers\GiftWrapModifier;
use SilverShop\Model\Modifiers\Tax\FlatTax;
use SilverShop\Model\Order;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;

/**
 * The paid-wrap fee math and pipeline behaviour: value() returns the chosen option's price only for a genuinely
 * gift-wrapped order, the zero line is hidden via ShowInTable(), and the modifier sorts before Tax.
 */
class GiftWrapModifierTest extends SapphireTest
{
    protected $usesDatabase = true;

    private function wrapOption(float $price, bool $active = true): GiftWrapOption
    {
        $option = GiftWrapOption::create(['Title' => 'Deluxe wrap', 'Price' => $price, 'Active' => $active]);
        $option->write();

        return $option;
    }

    private function giftOrder(int $optionID): Order
    {
        $order = Order::create(['Status' => 'Cart', 'IsGift' => true, 'GiftWrapOptionID' => $optionID]);
        $order->write();

        return $order;
    }

    public function testValueZeroWhenNotAGift(): void
    {
        $order = Order::create(['Status' => 'Cart']);
        $order->write();
        $modifier = GiftWrapModifier::create(['OrderID' => $order->ID]);

        $this->assertEqualsWithDelta(0.0, (float) $modifier->value(0), 0.001, 'no gift flag charges nothing');
    }

    public function testValueZeroWhenGiftButNoWrapChosen(): void
    {
        $order = Order::create(['Status' => 'Cart', 'IsGift' => true]);
        $order->write();
        $modifier = GiftWrapModifier::create(['OrderID' => $order->ID]);

        $this->assertEqualsWithDelta(0.0, (float) $modifier->value(0), 0.001, 'gift without a wrap charges nothing');
    }

    public function testValueZeroWhenChosenOptionInactive(): void
    {
        $option = $this->wrapOption(5.00, false);
        $order = $this->giftOrder((int) $option->ID);
        $modifier = GiftWrapModifier::create(['OrderID' => $order->ID]);

        $this->assertEqualsWithDelta(0.0, (float) $modifier->value(0), 0.001, 'an inactive option charges nothing');
    }

    public function testValueIsOptionPriceWhenGiftWrapped(): void
    {
        $option = $this->wrapOption(7.50);
        $order = $this->giftOrder((int) $option->ID);
        $modifier = GiftWrapModifier::create(['OrderID' => $order->ID]);

        $this->assertEqualsWithDelta(7.50, (float) $modifier->value(0), 0.001, 'charges the chosen option price');
    }

    public function testShowInTableTracksAmount(): void
    {
        $modifier = GiftWrapModifier::create();
        $modifier->Amount = 0;
        $this->assertFalse($modifier->ShowInTable(), 'a zero fee hides its line');

        $modifier->Amount = 7.50;
        $this->assertTrue($modifier->ShowInTable(), 'a charged fee shows its line');
    }

    public function testTableTitleIncludesOptionName(): void
    {
        $option = $this->wrapOption(7.50);
        $order = $this->giftOrder((int) $option->ID);
        $modifier = GiftWrapModifier::create(['OrderID' => $order->ID]);

        $this->assertSame('Gift wrapping (Deluxe wrap)', $modifier->getTableTitle());

        foreach (['Gift wrapping', 'Red gift wrapping'] as $name) {
            $option->Title = $name;
            $option->write();
            $modifier = GiftWrapModifier::create(['OrderID' => $order->ID]);
            $this->assertSame($name, $modifier->getTableTitle(), 'the words are not there twice');
        }
    }

    public function testRegisteredBeforeTaxInPipeline(): void
    {
        // Canonical pipeline: gift wrap sits before Tax, so the running total reads
        // SubTotal -> ... -> Gift wrap -> Tax. Array position = pipeline Sort (OrderTotalCalculator).
        Config::modify()->set(Order::class, 'modifiers', [
            GiftWrapModifier::class,
            FlatTax::class,
        ]);

        $option = $this->wrapOption(7.50);
        $order = $this->giftOrder((int) $option->ID);

        OrderTotalCalculator::create($order)->calculate();

        $wrap = $order->Modifiers()->filter('ClassName', GiftWrapModifier::class)->first();
        $tax = $order->Modifiers()->filter('ClassName', FlatTax::class)->first();

        $this->assertNotNull($wrap, 'the gift-wrap modifier is created and participates');
        $this->assertNotNull($tax, 'the tax modifier is present in the pipeline');
        $this->assertLessThan((int) $tax->Sort, (int) $wrap->Sort, 'gift wrap is sorted before tax');
        $this->assertEqualsWithDelta(7.50, (float) $wrap->Amount, 0.001, 'the wrap fee was charged');
    }
}
