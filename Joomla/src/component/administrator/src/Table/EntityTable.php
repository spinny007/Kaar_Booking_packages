<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Table;

defined('_JEXEC') or die;

use Joomla\CMS\Table\Table;

/** Shared behaviour for the simple record tables: real nulls, and created and modified times in UTC. */
abstract class EntityTable extends Table
{
    protected $_supportNullValue = true;

    /** Columns where an empty form value means "not set". */
    protected const NULLABLE = [];

    public function check(): bool
    {
        foreach (static::NULLABLE as $column) {
            if (in_array($this->$column ?? null, ['', 0, '0', '0000-00-00'], true)) {
                $this->$column = null;
            }
        }

        return parent::check();
    }

    public function store($updateNulls = true): bool
    {
        $now = gmdate('Y-m-d H:i:s');

        if ($this->hasField('created') && !$this->id) {
            $this->created = $now;
        }

        if ($this->hasField('modified')) {
            $this->modified = $this->id ? $now : null;
        }

        return parent::store($updateNulls);
    }
}
