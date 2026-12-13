<?php

declare(strict_types=1);

namespace SilverShop\GiftWrap\Tests\Checkout;

use SilverShop\GiftWrap\Checkout\GiftOptionsCheckoutComponent;
use SilverShop\GiftWrap\Extension\GiftOrderExtension;
use SilverShop\GiftWrap\Model\GiftWrapOption;
use SilverShop\Model\Order;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\DropdownField;

/**
 * The checkout gift-options component: the field group it builds (gated on config + available options), the
 * save/round-trip behaviour onto the Order, option-id validation, and message validation.
 */
class GiftOptionsCheckoutComponentTest extends SapphireTest
{
    protected $usesDatabase = true;

    private function component(): GiftOptionsCheckoutComponent
    {
        return GiftOptionsCheckoutComponent::create();
    }

    private function cart(): Order
    {
        $order = Order::create(['Status' => 'Cart']);
        $order->write();

        return $order;
    }

    public function testFormFieldsBaseSet(): void
    {
        $fields = $this->component()->getFormFields($this->cart());

        $this->assertNotNull($fields->fieldByName('IsGift'));
        $this->assertNotNull($fields->fieldByName('GiftMessage'));
        $this->assertNull($fields->fieldByName('GiftFrom'), 'From/To are hidden by default');
        $this->assertNull($fields->fieldByName('GiftWrapOptionID'), 'no picker without any options');
    }

    public function testFromToAppearWhenEnabled(): void
    {
        Config::modify()->set(GiftOrderExtension::class, 'enable_from_to', true);
        $fields = $this->component()->getFormFields($this->cart());

        $this->assertNotNull($fields->fieldByName('GiftFrom'));
        $this->assertNotNull($fields->fieldByName('GiftTo'));
    }

    public function testWrapPickerListsActiveOptionsOnly(): void
    {
        $active = GiftWrapOption::create(['Title' => 'Deluxe', 'Price' => 5, 'Active' => true]);
        $active->write();
        GiftWrapOption::create(['Title' => 'Hidden', 'Active' => false])->write();

        $picker = $this->component()->getFormFields($this->cart())->fieldByName('GiftWrapOptionID');
        $this->assertInstanceOf(DropdownField::class, $picker);

        $source = $picker->getSource();
        $this->assertArrayHasKey((int) $active->ID, $source);
        $this->assertArrayHasKey(0, $source, 'a "no gift wrapping" choice is offered');
        $this->assertCount(2, $source, 'inactive options are excluded from the picker');
    }

    public function testSetDataWritesGiftFieldsAndValidatesOption(): void
    {
        $option = GiftWrapOption::create(['Title' => 'Deluxe', 'Price' => 5, 'Active' => true]);
        $option->write();
        $inactive = GiftWrapOption::create(['Title' => 'Old', 'Price' => 3, 'Active' => false]);
        $inactive->write();

        $order = $this->cart();
        $component = $this->component();

        $component->setData($order, [
            'IsGift' => true,
            'GiftMessage' => 'Enjoy',
            'GiftWrapOptionID' => $option->ID,
        ]);
        $this->assertTrue((bool) $order->IsGift);
        $this->assertSame('Enjoy', $order->GiftMessage);
        $this->assertSame((int) $option->ID, (int) $order->GiftWrapOptionID);

        // An inactive / stale option id is not storable -> cleared.
        $component->setData($order, ['IsGift' => true, 'GiftWrapOptionID' => $inactive->ID]);
        $this->assertSame(0, (int) $order->GiftWrapOptionID, 'an inactive option id is rejected');
    }

    public function testSetDataClearsEverythingWhenNotGift(): void
    {
        $order = Order::create(['Status' => 'Cart', 'IsGift' => true, 'GiftMessage' => 'hi', 'GiftFrom' => 'A']);
        $order->write();

        $this->component()->setData($order, ['IsGift' => false]);
        $this->assertFalse((bool) $order->IsGift);
        $this->assertNull($order->GiftMessage);
        $this->assertSame(0, (int) $order->GiftWrapOptionID);
    }

    public function testGetDataRoundTrip(): void
    {
        $order = Order::create(['Status' => 'Cart', 'IsGift' => true, 'GiftMessage' => 'hi', 'GiftTo' => 'Bob']);
        $order->write();

        $data = $this->component()->getData($order);
        $this->assertTrue($data['IsGift']);
        $this->assertSame('hi', $data['GiftMessage']);
        $this->assertSame('Bob', $data['GiftTo']);
    }

    public function testValidateRejectsTooLongMessage(): void
    {
        Config::modify()->set(GiftOrderExtension::class, 'max_message_length', 10);
        $order = $this->cart();

        $this->expectException(ValidationException::class);
        $this->component()->validateData($order, ['IsGift' => true, 'GiftMessage' => str_repeat('x', 11)]);
    }

    /**
     * The From / To columns hold 100 characters: a longer name is an error on its field, not a server error.
     */
    public function testValidateRejectsTooLongFromAndTo(): void
    {
        Config::modify()->set(GiftOrderExtension::class, 'enable_from_to', true);
        $order = $this->cart();
        $fields = $this->component()->getFormFields($order);
        $this->assertSame(100, $fields->dataFieldByName('GiftFrom')->getMaxLength());

        $this->assertTrue($this->component()->validateData($order, [
            'IsGift' => true,
            'GiftFrom' => str_repeat('a', 100),
            'GiftTo' => 'Sam',
        ]));
        try {
            $this->component()->validateData($order, ['IsGift' => true, 'GiftTo' => str_repeat('b', 101)]);
            $this->fail('A name of 101 characters passed');
        } catch (ValidationException $e) {
            $this->assertSame('GiftTo', $e->getResult()->getMessages()[0]['fieldName'] ?? '');
        }
    }

    public function testValidateRequiresMessageWhenConfigured(): void
    {
        Config::modify()->set(GiftOrderExtension::class, 'require_message_when_gift', true);
        $order = $this->cart();

        $this->expectException(ValidationException::class);
        $this->component()->validateData($order, ['IsGift' => true, 'GiftMessage' => '   ']);
    }

    public function testValidatePassesForNonGiftEvenWhenMessageRequired(): void
    {
        Config::modify()->set(GiftOrderExtension::class, 'require_message_when_gift', true);
        $order = $this->cart();

        $this->assertTrue(
            $this->component()->validateData($order, ['IsGift' => false]),
            'the message rule only applies when the gift box is ticked'
        );
    }
}
