<?php

declare(strict_types=1);

namespace SilverShop\GiftWrap\Model;

use SilverStripe\AssetAdmin\Forms\UploadField;
use SilverStripe\Assets\Image;
use SilverStripe\Forms\FieldList;
use SilverStripe\ORM\DataList;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Permission;

/**
 * A reusable, CMS-managed gift-wrap option: a name, a price (charged as an untaxed order modifier when chosen),
 * an optional preview image, an active flag and a sort order. This is the BigCommerce / Adobe Commerce "reusable
 * wrap options" shape. Managed under CMS -> Gift wrapping (see {@see \SilverShop\GiftWrap\Admin\GiftWrapAdmin}).
 *
 * @property string $Title
 * @property float $Price
 * @property string $Description
 * @property bool $Active
 * @property int $Sort
 * @property int $ImageID
 * @method Image Image()
 */
class GiftWrapOption extends DataObject
{
    private static string $table_name = 'SilverShop_GiftWrapOption';

    private static array $db = [
        'Title' => 'Varchar(255)',
        'Price' => 'Currency',
        'Description' => 'Varchar(255)',
        'Active' => 'Boolean',
        'Sort' => 'Int',
    ];

    private static array $has_one = [
        'Image' => Image::class,
    ];

    private static array $owns = [
        'Image',
    ];

    private static array $defaults = [
        'Active' => true,
    ];

    private static string $default_sort = '"Sort" ASC, "Title" ASC';

    private static string $singular_name = 'Gift wrap option';

    private static string $plural_name = 'Gift wrap options';

    // Names only: Silverstripe then shows each column with its label from fieldLabels(), in the CMS language
    private static array $summary_fields = [
        'Title',
        'NicePrice',
        'Active.Nice',
    ];

    private static array $searchable_fields = [
        'Title',
        'Active',
    ];

    /**
     * The active options, in sort order, for the checkout picker. Not called active(): PHP method names ignore case, so
     * that one took the place of the Active field ($obj('Active'), searching on it in the CMS list).
     *
     * @return DataList<static>
     */
    public static function available(): DataList
    {
        return static::get()->filter('Active', true);
    }

    /** The price formatted as currency (for the summary grid and labels). */
    public function getNicePrice(): string
    {
        return (string) $this->dbObject('Price')->Nice();
    }

    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();
        $fields->removeByName('Sort');

        $fields->dataFieldByName('Price')?->setDescription(_t(
            self::class . '.PriceDesc',
            'Charged as a gift-wrap fee on the order. Treated as VAT-inclusive by default.'
        ));
        $fields->dataFieldByName('Description')?->setDescription(_t(
            self::class . '.DescriptionDesc',
            'Optional short line shown next to the option at checkout.'
        ));

        $image = $fields->dataFieldByName('Image');
        if ($image instanceof UploadField) {
            $image->setFolderName('gift-wrap')->setAllowedFileCategories('image');
        }

        return $fields;
    }

    /**
     * @param bool $includerelations
     * @return array<string, string>
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Title'] = _t(self::class . '.db_Title', 'Name');
        $labels['Price'] = _t(self::class . '.db_Price', 'Price');
        $labels['Description'] = _t(self::class . '.db_Description', 'Description');
        $labels['Active'] = _t(self::class . '.db_Active', 'Active');
        $labels['Image'] = _t(self::class . '.Image', 'Preview image');
        // the columns of the CMS list, in the CMS language too
        $labels['NicePrice'] = $labels['Price'];
        $labels['Active.Nice'] = $labels['Active'];

        return $labels;
    }

    public function canView($member = null): bool
    {
        return true;
    }

    public function canEdit($member = null): bool
    {
        return Permission::check('CMS_ACCESS', 'any', $member);
    }

    public function canCreate($member = null, $context = []): bool
    {
        return Permission::check('CMS_ACCESS', 'any', $member);
    }

    public function canDelete($member = null): bool
    {
        return Permission::check('CMS_ACCESS', 'any', $member);
    }
}
