<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Entity;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Pagination\Pagination;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\User\User;
use KaarBooking\Component\KaarBooking\Administrator\View\Ui;

/** One searchable, filtered and paged list. Each view names its columns and says how a cell looks. */
abstract class RecordListView extends BaseHtmlView
{
    /** @var list<array<string, mixed>> */
    public array $items = [];
    /** @var array<string, string> Column name => language key. The first column opens the record. */
    public array $columns = [];
    /** Name of the edit screen, or empty when the list has none. */
    public string $record = '';
    public string $tab = '';
    /** Shows a checkbox on each row for the actions in the toolbar. */
    public bool $selectable = false;
    public ?Pagination $pagination = null;
    public ?Form $filterForm = null;
    /** @var array<string, mixed> */
    public array $activeFilters = [];
    protected User $user;

    public function display($tpl = null): void
    {
        $this->user = Factory::getApplication()->getIdentity();

        if (!$this->allowed()) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $model = $this->getModel();
        $this->tab = $this->tab ?: $this->getName();
        $this->items = array_map('get_object_vars', $model->getItems() ?: []);
        $this->pagination = $model->getPagination();
        $this->filterForm = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();
        $this->prepare();
        ToolbarHelper::title($this->title(), 'list');
        $this->toolbar();
        $this->addTemplatePath(JPATH_COMPONENT_ADMINISTRATOR . '/tmpl/recordlist');
        parent::display($tpl);
    }

    /** Address of this list, used by its form. */
    public function address(): string
    {
        return 'view=' . $this->getName();
    }

    /** HTML for one cell. Text must be escaped here. */
    public function cell(string $column, array $item): string
    {
        return Ui::text($item[$column] ?? '');
    }

    public function editLink(array $item, string $label): string
    {
        $link = $this->user->authorise('core.edit', 'com_kaarbooking') ? Ui::link('task=' . $this->record . '.edit&id=' . (int) $item['id'], $label) : Ui::text($label);

        return $link . (!empty($item['checked_out']) ? '<br><small>' . Text::sprintf('COM_KAARBOOKING_OPEN_BY', Ui::text($item['editor'] ?? '')) . '</small>' : '');
    }

    protected function allowed(): bool
    {
        return $this->user->authorise('core.manage', 'com_kaarbooking');
    }

    protected function title(): string
    {
        return Text::_('COM_KAARBOOKING_' . strtoupper($this->getName()));
    }

    protected function prepare(): void
    {
    }

    protected function toolbar(): void
    {
        if ($this->record !== '' && $this->user->authorise('core.create', 'com_kaarbooking')) {
            ToolbarHelper::addNew($this->record . '.add', 'COM_KAARBOOKING_ADD_' . strtoupper($this->record));
        }
    }
}