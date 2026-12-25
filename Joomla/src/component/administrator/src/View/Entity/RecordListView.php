<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Entity;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Database\DatabaseInterface;

/** A plain list for short setup tables. The first column links to the edit screen. */
abstract class RecordListView extends BaseHtmlView
{
    /** @var list<array<string, mixed>> */
    public array $items = [];
    /** @var array<string, string> Column name => language key */
    public array $columns = [];
    public string $record = '';

    abstract protected function query(): string;

    public function display($tpl = null): void
    {
        $user = Factory::getApplication()->getIdentity();

        if (!$user->authorise('core.manage', 'com_kaarbooking')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $this->items = Factory::getContainer()->get(DatabaseInterface::class)->setQuery($this->query())->loadAssocList() ?: [];
        ToolbarHelper::title(Text::_('COM_KAARBOOKING_' . strtoupper($this->getName())), 'list');

        if ($user->authorise('core.create', 'com_kaarbooking')) {
            ToolbarHelper::addNew($this->record . '.add');
        }

        $this->addTemplatePath(JPATH_COMPONENT_ADMINISTRATOR . '/tmpl/recordlist');
        parent::display($tpl);
    }
}
