<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\AdminModel;

/** Shared base for the edit screens. Each model only adds the rules of its own record. */
abstract class EntityModel extends AdminModel
{
    protected $option = 'com_kaarbooking';

    public function getForm($data = [], $loadData = true)
    {
        return $this->loadForm('com_kaarbooking.' . $this->getName(), $this->getName(), ['control' => 'jform', 'load_data' => $loadData]) ?: false;
    }

    protected function loadFormData(): mixed
    {
        $data = Factory::getApplication()->getUserState('com_kaarbooking.edit.' . $this->getName() . '.data', []);

        return $data ?: $this->getItem();
    }

    /** Rejects the form with a message shown above it, keeping what was typed. */
    protected function reject(string $message): bool
    {
        $this->setError($message);

        return false;
    }

    protected function exists(string $table, string $column, string $value, int $exceptId): bool
    {
        $db = $this->getDatabase();

        return (int) $db->setQuery(
            'SELECT COUNT(*) FROM ' . $db->quoteName($table) . ' WHERE ' . $db->quoteName($column) . ' = ' . $db->quote($value) . ' AND id <> ' . $exceptId
        )->loadResult() > 0;
    }

    protected function alias(string $title): string
    {
        return mb_substr(trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($title)), '-') ?: 'item', 0, 150) . '-' . bin2hex(random_bytes(3));
    }
}
