<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Router\Route;

/** @var KaarBooking\Component\KaarBooking\Administrator\View\Entity\EditView $this */
?>
<form action="<?php echo Route::_('index.php?option=com_kaarbooking&view=' . $this->getName() . '&layout=edit&id=' . (int) $this->item->id); ?>" method="post" enctype="multipart/form-data" name="adminForm" id="adminForm" class="form-validate kaar-booking">
    <?php foreach ($this->form->getFieldsets() as $fieldset) : ?>
        <fieldset class="options-form"><?php echo $this->form->renderFieldset($fieldset->name); ?></fieldset>
    <?php endforeach; ?>
    <input type="hidden" name="task" value="">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
