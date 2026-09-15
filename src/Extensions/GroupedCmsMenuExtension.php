<?php

namespace XD\GroupedCmsMenu\Extensions;

use SilverStripe\Admin\CMSMenu;
use SilverStripe\Admin\LeftAndMain;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Extension;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\Model\List\GroupedList;
use SilverStripe\ORM\FieldType\DBField;
use SilverStripe\ORM\FieldType\DBText;
use SilverStripe\View\Requirements;

/**
 * Collapsible, grouped CMS menu for Silverstripe CMS 6.
 *
 * Groups the NATIVE LeftAndMain menu by the LeftAndMain.menu_groups config, overriding
 * only LeftAndMain_MenuList.ss — so the native sidebar (collapse toggle + version
 * indicator) is kept intact. Colours and the logo are intentionally left to the project
 * theme (e.g. its cms.css + a LeftAndMain_MenuLogo.ss override).
 *
 * Config (in the PROJECT):
 *   SilverStripe\Admin\LeftAndMain:
 *     menu_groups:
 *       Shop:
 *         icon_class: 'fas fa-shopping-cart'   # any font-icon-* or fa class
 *         priority: 0                          # optional; higher shows first
 *         items:
 *           - SilverShop-Admin-OrdersAdmin     # menu item Codes (\ -> -)
 *
 * Font Awesome (so fas/far/fal menu_icon_class icons render):
 *   free CDN is loaded by default; set a kit id for the paid/pro version:
 *     XD\GroupedCmsMenu\Extensions\GroupedCmsMenuExtension:
 *       fontawesome_kit: '02a2eea282'          # loads the FA kit instead of the free CDN
 *       fontawesome_css: null                  # or override the free stylesheet URL
 *
 * @property LeftAndMain $owner
 */
class GroupedCmsMenuExtension extends Extension
{
    /** Font Awesome kit id (pro). When set, the kit is loaded and fontawesome_css is ignored. */
    private static ?string $fontawesome_kit = null;

    /** Free Font Awesome stylesheet, used when no kit id is set. Set to null to load nothing. */
    private static ?string $fontawesome_css = 'https://use.fontawesome.com/releases/v5.15.4/css/all.css';

    /** Remove the built-in Help menu item. */
    private static bool $remove_help_menu_item = true;

    public function onInit(): void
    {
        if (Config::inst()->get(static::class, 'remove_help_menu_item')) {
            CMSMenu::remove_menu_item('Help');
        }

        if ($kit = Config::inst()->get(static::class, 'fontawesome_kit')) {
            Requirements::insertHeadTags(
                '<script src="https://kit.fontawesome.com/' . $kit . '.js" crossorigin="anonymous"></script>',
                'xd-cms-theme-fontawesome'
            );
        } elseif ($css = Config::inst()->get(static::class, 'fontawesome_css')) {
            Requirements::insertHeadTags(
                '<link rel="stylesheet" href="' . $css . '" crossorigin="anonymous">',
                'xd-cms-theme-fontawesome'
            );
        }
    }

    /**
     * Grouped version of the native CMS main menu. Rendered by this module's
     * LeftAndMain_MenuList.ss override. Groups with 2+ present items become collapsible
     * parents; single-item groups and ungrouped items render as normal rows.
     */
    public function GroupedMainMenu(): ArrayList
    {
        $items = $this->getOwner()->MainMenu();
        $groups = (array) $this->getOwner()->config()->get('menu_groups');

        // Map each configured menu-item code -> group + sort metadata.
        $itemsToGroup = [];
        $groupSort = 0;
        foreach ($groups as $groupName => $settings) {
            $children = $settings['items'] ?? [];
            if (!count($children)) {
                continue;
            }
            $priority = $settings['priority'] ?? $groupSort;
            $itemSort = 0;
            foreach ($children as $code) {
                $itemsToGroup[$code] = [
                    'Group' => $groupName,
                    'Priority' => $priority,
                    'SortOrder' => $itemSort++,
                ];
            }
            $groupSort--;
        }

        // Tag each live menu item with its group (or itself when ungrouped).
        foreach ($items as $item) {
            if (isset($itemsToGroup[$item->Code])) {
                $item->Group = $itemsToGroup[$item->Code]['Group'];
                $item->Priority = $itemsToGroup[$item->Code]['Priority'];
                $item->SortOrder = $itemsToGroup[$item->Code]['SortOrder'];
            } else {
                $item->Group = $item->Code;
                $priority = $item->MenuItem->priority ?? null;
                $item->Priority = is_numeric($priority) ? $priority : -1;
                $item->SortOrder = 0;
            }
        }

        $result = ArrayList::create();
        $grouped = GroupedList::create($items->sort(['Priority' => 'DESC']))->groupBy('Group');

        foreach ($grouped as $groupName => $children) {
            if ($children->count() > 1) {
                $active = false;
                foreach ($children as $child) {
                    if ($child->LinkingMode === 'current') {
                        $active = true;
                    }
                }
                $code = str_replace(' ', '_', (string) $groupName);
                $alphabetical = $groups[$groupName]['alphabetical'] ?? false;
                $result->push(ArrayData::create([
                    'Title' => _t('XD\\GroupedCmsMenu\\Group.' . $code, $groupName),
                    'IconClass' => $groups[$groupName]['icon_class'] ?? 'font-icon-menu-modeladmin',
                    'Code' => DBField::create_field(DBText::class, $code),
                    'Link' => $children->first()->Link,
                    'LinkingMode' => $active ? 'current' : 'link',
                    'Children' => $alphabetical ? $children->sort('Title') : $children->sort('SortOrder'),
                ]));
            } else {
                $result->push($children->first());
            }
        }

        return $result;
    }
}
