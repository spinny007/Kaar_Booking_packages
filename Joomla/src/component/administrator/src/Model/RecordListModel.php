<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\QueryInterface;

/** Shared base for the lists. Each model names its tables, search columns and filters; Joomla does the paging. */
abstract class RecordListModel extends ListModel
{
    /** Filter name => column. The filter form of the same name shows the choices. */
    protected const FILTERS = [];
    /** Columns that the search box looks in. */
    protected const SEARCH = [];
    protected const ORDER = 'a.id';

    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $config['filter_fields'] ??= array_keys(static::FILTERS);
        parent::__construct($config, $factory);
    }

    abstract protected function select(QueryInterface $query): void;

    protected function getListQuery(): QueryInterface
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true);
        $this->select($query);

        foreach (static::FILTERS as $name => $column) {
            $value = $this->filter($name);

            if ($value !== '') {
                $query->where($column . ' = ' . $db->quote($value));
            }
        }

        $search = $this->filter('search');

        if ($search !== '' && static::SEARCH) {
            $needle = $db->quote('%' . $db->escape($search, true) . '%', false);
            $query->where('(' . implode(' OR ', array_map(static fn (string $column): string => $column . ' LIKE ' . $needle, static::SEARCH)) . ')');
        }

        return $query->order(static::ORDER);
    }

    protected function filter(string $name): string
    {
        $value = $this->getState('filter.' . $name, '');

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /** Adds the name of the person who has the record open. */
    protected function withEditor(QueryInterface $query): void
    {
        $query->select('editor.name AS editor')->join('LEFT', '#__users AS editor ON editor.id = a.checked_out');
    }
}