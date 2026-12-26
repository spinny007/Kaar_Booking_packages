<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Api\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Uri\Uri;
use KaarBooking\Component\KaarBooking\Api\Service\BookingJson;

final class PackagesController extends BaseJsonController
{
    protected const VISITOR_TASKS = ['display' => 5];

    public function display($cachable = false, $urlparams = []): never
    {
        $services = $this->services();
        $db = $services->db();
        $now = $db->quote(gmdate('Y-m-d H:i:s'));
        // Only what can be booked now, the same rule as for estimates.
        $rows = $db->setQuery(
            'SELECT id, title, alias, summary, duration_days, duration_nights, booking_mode, capacity, base_price, currency FROM #__kaar_packages WHERE state = 1'
            . ' AND (sale_start IS NULL OR sale_start <= ' . $now . ') AND (sale_end IS NULL OR sale_end >= ' . $now . ') ORDER BY ordering, title'
        )->loadAssocList() ?: [];
        $ids = implode(',', array_map('intval', array_column($rows, 'id'))) ?: '0';
        $items = $images = [];

        foreach ($db->setQuery("SELECT package_id, item_type, title, description FROM #__kaar_package_items WHERE state = 1 AND package_id IN ({$ids}) ORDER BY ordering")->loadAssocList() as $item) {
            $items[$item['package_id']][] = array_diff_key($item, ['package_id' => 0]);
        }

        foreach ($db->setQuery("SELECT subject_id, path FROM #__kaar_media WHERE subject_type = 'package' AND subject_id IN ({$ids}) ORDER BY ordering")->loadAssocList() as $image) {
            $images[$image['subject_id']][] = Uri::root() . $image['path'];
        }

        $this->respond(['data' => array_map(static fn (array $row): array => $row + [
            'items' => $items[$row['id']] ?? [],
            'images' => array_slice($images[$row['id']] ?? [], 0, 4),
            'total' => BookingJson::money($services->estimate()->package($row, 1), (string) $row['currency']),
        ], $rows)]);
    }
}
