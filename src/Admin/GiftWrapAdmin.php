<?php

declare(strict_types=1);

namespace SilverShop\GiftWrap\Admin;

use SilverShop\GiftWrap\Model\GiftWrapOption;
use SilverStripe\Admin\ModelAdmin;
use SilverStripe\Forms\GridField\GridFieldConfig;
use Symbiote\GridFieldExtensions\GridFieldOrderableRows;

/**
 * CMS admin for managing the reusable gift-wrap options (name, price, preview image, active flag) under
 * CMS -> Gift wrapping. The options grid is drag-sortable on the Sort column via GridFieldOrderableRows
 * (shipped by core's symbiote/silverstripe-gridfieldextensions dependency).
 */
class GiftWrapAdmin extends ModelAdmin
{
    private static string $url_segment = 'gift-wrapping';

    private static string $menu_title = 'Gift wrapping';

    private static string $menu_icon_class = 'font-icon-tags';

    private static array $managed_models = [
        GiftWrapOption::class,
    ];

    protected function getGridFieldConfig(): GridFieldConfig
    {
        $config = parent::getGridFieldConfig();

        if ($this->getModelClass() === GiftWrapOption::class) {
            $config->addComponent(GridFieldOrderableRows::create('Sort'));
        }

        return $config;
    }
}
