<?php

declare(strict_types=1);

namespace SilverShop\GiftWrap\Tests\Extension;

use SilverShop\GiftWrap\Model\GiftWrapOption;
use SilverShop\Model\Order;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Tab;
use SilverStripe\Forms\TabSet;

/**
 * The order-level gift data and accessors added to {@see Order}: the fields persist, IsGiftWrapped()/GiftWrapFee()
 * gate correctly on the flag + an active option, NiceGiftMessage() is safe HTML, and the CMS gift panel only
 * shows for gift orders.
 */
class GiftOrderExtensionTest extends SapphireTest
{
    protected $usesDatabase = true;

    public function testGiftFieldsPersist(): void
    {
        $order = Order::create([
            'IsGift' => true,
            'GiftMessage' => "Happy birthday!\nLove, us",
            'GiftFrom' => 'Alice',
            'GiftTo' => 'Bob',
        ]);
        $order->write();

        $reloaded = Order::get()->byID($order->ID);
        $this->assertNotNull($reloaded);
        $this->assertTrue((bool) $reloaded->IsGift);
        $this->assertSame('Alice', $reloaded->GiftFrom);
        $this->assertSame('Bob', $reloaded->GiftTo);
        $this->assertStringContainsString('Happy birthday', (string) $reloaded->GiftMessage);
    }

    public function testIsGiftWrappedRequiresFlagAndActiveOption(): void
    {
        $option = GiftWrapOption::create(['Title' => 'Wrap', 'Price' => 5, 'Active' => true]);
        $option->write();

        $noFlag = Order::create(['IsGift' => false, 'GiftWrapOptionID' => $option->ID]);
        $noFlag->write();
        $this->assertFalse($noFlag->IsGiftWrapped(), 'no gift flag => not wrapped');
        $this->assertEqualsWithDelta(0.0, $noFlag->GiftWrapFee(), 0.001);

        $wrapped = Order::create(['IsGift' => true, 'GiftWrapOptionID' => $option->ID]);
        $wrapped->write();
        $this->assertTrue($wrapped->IsGiftWrapped());
        $this->assertEqualsWithDelta(5.0, $wrapped->GiftWrapFee(), 0.001);
    }

    public function testInactiveOptionIsNotWrapped(): void
    {
        $option = GiftWrapOption::create(['Title' => 'Wrap', 'Price' => 5, 'Active' => false]);
        $option->write();
        $order = Order::create(['IsGift' => true, 'GiftWrapOptionID' => $option->ID]);
        $order->write();

        $this->assertFalse($order->IsGiftWrapped(), 'an inactive option => not wrapped');
        $this->assertEqualsWithDelta(0.0, $order->GiftWrapFee(), 0.001);
    }

    public function testNiceGiftMessageEscapesAndKeepsLineBreaks(): void
    {
        $order = Order::create(['IsGift' => true, 'GiftMessage' => "a<b>\nx"]);
        $order->write();

        $html = (string) $order->NiceGiftMessage();
        $this->assertStringContainsString('&lt;b&gt;', $html, 'user HTML is escaped');
        $this->assertStringContainsString('<br', $html, 'newlines become <br>');
    }

    public function testHasGiftDetails(): void
    {
        $plain = Order::create(['IsGift' => false]);
        $plain->write();
        $this->assertFalse($plain->HasGiftDetails());

        $withMessage = Order::create(['IsGift' => true, 'GiftMessage' => 'hi']);
        $withMessage->write();
        $this->assertTrue($withMessage->HasGiftDetails());
    }

    public function testCmsGiftPanelOnlyForGiftOrders(): void
    {
        $gift = Order::create(['IsGift' => true, 'GiftMessage' => 'hi']);
        $gift->write();
        $giftFields = FieldList::create(TabSet::create('Root', Tab::create('Main')));
        $gift->updateCMSFields($giftFields);
        $this->assertNotNull(
            $giftFields->dataFieldByName('GiftMessageReadonly'),
            'a gift order gets the read-only gift panel'
        );

        $plain = Order::create(['IsGift' => false]);
        $plain->write();
        $plainFields = FieldList::create(TabSet::create('Root', Tab::create('Main')));
        $plain->updateCMSFields($plainFields);
        $this->assertNull(
            $plainFields->dataFieldByName('GiftMessageReadonly'),
            'a non-gift order gets no gift panel'
        );
    }
}
