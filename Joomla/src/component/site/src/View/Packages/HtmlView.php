<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Site\View\Packages;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;

final class HtmlView extends BaseHtmlView
{
    /** @var list<array<string, mixed>> Each with its "items" and its price in minor units, tax included */
    public array $packages = [];

    public function display($tpl = null): void
    {
        $services = Factory::getApplication()->bootComponent('com_kaarbooking')->services();
        $packages = $services->db()->setQuery('SELECT * FROM #__kaar_packages WHERE state = 1 ORDER BY ordering, title')->loadAssocList('id') ?: [];
        $items = $packages ? $services->db()->setQuery(
            'SELECT package_id, title FROM #__kaar_package_items WHERE state = 1 AND package_id IN (' . implode(',', array_map('intval', array_keys($packages))) . ') ORDER BY ordering, id'
        )->loadAssocList() : [];

        foreach ($packages as $id => $package) {
            $this->packages[] = $package + [
                'items' => array_column(array_filter($items, static fn (array $item): bool => (int) $item['package_id'] === (int) $id), 'title'),
                'price' => $services->estimate()->package($package, 1),
            ];
        }

        $this->getDocument()->setTitle(Text::_('COM_KAARBOOKING_PACKAGES_HEADING'));
        $this->getDocument()->getWebAssetManager()->useStyle('com_kaarbooking.site');
        parent::display($tpl);
    }
}
