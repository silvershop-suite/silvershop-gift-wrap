<?php

declare(strict_types=1);

namespace SilverShop\GiftWrap\Tests\Model;

use SilverShop\GiftWrap\Model\GiftWrapOption;
use SilverStripe\Dev\SapphireTest;

/**
 * The CMS-managed wrap-option model: the available() scope (filter + sort), currency formatting, the active default,
 * and the scaffolded CMS fields.
 */
class GiftWrapOptionTest extends SapphireTest
{
    protected $usesDatabase = true;

    public function testActiveScopeExcludesInactiveAndSorts(): void
    {
        $b = GiftWrapOption::create(['Title' => 'B', 'Price' => 2, 'Active' => true, 'Sort' => 2]);
        $b->write();
        $a = GiftWrapOption::create(['Title' => 'A', 'Price' => 1, 'Active' => true, 'Sort' => 1]);
        $a->write();
        $hidden = GiftWrapOption::create(['Title' => 'Hidden', 'Active' => false, 'Sort' => 0]);
        $hidden->write();

        $active = GiftWrapOption::available();
        $this->assertSame(2, $active->count(), 'inactive options are excluded');
        $this->assertSame(
            [(int) $a->ID, (int) $b->ID],
            array_map('intval', $active->column('ID')),
            'active options come back in Sort order'
        );
    }

    public function testNicePriceFormatsCurrency(): void
    {
        $option = GiftWrapOption::create(['Title' => 'Wrap', 'Price' => 4.5]);
        $option->write();

        $this->assertStringContainsString('4.50', $option->getNicePrice());
    }

    public function testDefaultsToActive(): void
    {
        $this->assertTrue((bool) GiftWrapOption::create()->Active, 'a new option defaults to active');
    }

    public function testCmsFieldsBuild(): void
    {
        $fields = GiftWrapOption::create()->getCMSFields();

        $this->assertNotNull($fields->dataFieldByName('Title'));
        $this->assertNotNull($fields->dataFieldByName('Price'));
        $this->assertNull($fields->dataFieldByName('Sort'), 'Sort is handled by drag-ordering, not a raw field');
    }

    /**
     * The Active field stays a field: the CMS list can search and show it (a method active() used to take its place
     * and the list gave an error).
     */
    public function testActiveIsAFieldTheCmsListCanSearch(): void
    {
        $option = GiftWrapOption::singleton();

        $this->assertInstanceOf(\SilverStripe\ORM\FieldType\DBBoolean::class, $option->obj('Active'));
        $this->assertNotNull($option->getDefaultSearchContext()->getFields()->dataFieldByName('Active'));
    }

    public function testListColumnsAreInTheCmsLanguage(): void
    {
        $columns = \SilverStripe\i18n\i18n::with_locale('nl_NL', fn (): array => GiftWrapOption::create()->summaryFields());

        $this->assertSame(['Title' => 'Naam', 'NicePrice' => 'Prijs', 'Active.Nice' => 'Actief'], $columns);
    }
}
