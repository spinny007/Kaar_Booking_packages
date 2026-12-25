<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Entity;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

/** One edit screen for every simple record. The form XML decides what it shows. */
abstract class EditView extends BaseHtmlView
{
    public Form $form;
    public object $item;

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        $user = $app->getIdentity();
        $model = $this->getModel();
        $this->item = $model->getItem() ?: throw new \RuntimeException(Text::_('COM_KAARBOOKING_RECORD_NOT_FOUND'), 404);
        $this->form = $model->getForm();
        $isNew = !(int) $this->item->id;

        if (!$user->authorise($isNew ? 'core.create' : 'core.edit', 'com_kaarbooking')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $app->getInput()->set('hidemainmenu', true);
        $name = $this->getName();
        ToolbarHelper::title(Text::_('COM_KAARBOOKING_' . ($isNew ? 'ADD_' : 'EDIT_') . strtoupper($name)), 'pencil');
        ToolbarHelper::apply($name . '.apply');
        ToolbarHelper::save($name . '.save');
        ToolbarHelper::cancel($name . '.cancel', $isNew ? 'JTOOLBAR_CANCEL' : 'JTOOLBAR_CLOSE');
        $this->getDocument()->getWebAssetManager()->useScript('keepalive')->useScript('form.validate');
        $this->addTemplatePath(JPATH_COMPONENT_ADMINISTRATOR . '/tmpl/entity');
        $this->setLayout('edit');
        parent::display($tpl);
    }
}
