<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Model;

defined('_JEXEC') or die;

final class PackageModel extends EntityModel
{
    public function getItem($pk = null)
    {
        $item = parent::getItem($pk);

        if ($item && (int) $item->id > 0) {
            $titles = $this->getDatabase()->setQuery(
                "SELECT title FROM #__kaar_package_items WHERE state = 1 AND item_type = 'included' AND package_id = " . (int) $item->id . ' ORDER BY ordering'
            )->loadColumn() ?: [];
            $item->inclusions = implode("\n", $titles);
        }

        return $item;
    }

    public function save($data): bool
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($data['inclusions'] ?? '')) ?: [])));
        unset($data['inclusions']);

        if (!(int) ($data['id'] ?? 0)) {
            $data['alias'] = $this->alias((string) $data['title']);
        }

        $db = $this->getDatabase();
        $db->transactionStart();

        try {
            if (!parent::save($data)) {
                $db->transactionRollback();

                return false;
            }

            $id = (int) $this->getState($this->getName() . '.id');
            $db->setQuery("DELETE FROM #__kaar_package_items WHERE item_type = 'included' AND package_id = " . $id)->execute();

            foreach ($lines as $ordering => $title) {
                $item = (object) ['package_id' => $id, 'item_type' => 'included', 'title' => mb_substr($title, 0, 255), 'description' => null, 'ordering' => $ordering, 'state' => 1];
                $db->insertObject('#__kaar_package_items', $item);
            }

            $db->transactionCommit();
        } catch (\Throwable $error) {
            $db->transactionRollback();

            throw $error;
        }

        return true;
    }
}
