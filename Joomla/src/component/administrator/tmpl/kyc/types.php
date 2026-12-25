<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var KaarBooking\Component\KaarBooking\Administrator\View\Kyc\HtmlView $this */
?>
<div class="kaar-booking">
    <div class="kaar-list"><table class="table">
        <caption class="visually-hidden"><?php echo Text::_('COM_KAARBOOKING_PAPER_TYPES'); ?></caption>
        <thead><tr><?php foreach (['COM_KAARBOOKING_PAPER', 'COM_KAARBOOKING_PAPER_OWNER', 'COM_KAARBOOKING_REQUIRED', 'COM_KAARBOOKING_NEEDS_EXPIRY'] as $label) : ?><th scope="col"><?php echo Text::_($label); ?></th><?php endforeach; ?></tr></thead>
        <tbody>
        <?php foreach ($this->types as $type) : ?>
            <tr><th scope="row"><?php echo $this->escape($type['title']); ?></th>
                <td data-label="<?php echo Text::_('COM_KAARBOOKING_PAPER_OWNER'); ?>"><?php echo Text::_('COM_KAARBOOKING_OWNER_' . strtoupper((string) $type['subject_type'])); ?></td>
                <td data-label="<?php echo Text::_('COM_KAARBOOKING_REQUIRED'); ?>"><?php echo Text::_((int) $type['required_for_compliance'] ? 'JYES' : 'JNO'); ?></td>
                <td data-label="<?php echo Text::_('COM_KAARBOOKING_NEEDS_EXPIRY'); ?>"><?php echo Text::_((int) $type['expiry_required'] ? 'JYES' : 'JNO'); ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <form action="<?php echo Route::_('index.php?option=com_kaarbooking&task=kyc.saveType'); ?>" method="post" class="kaar-form mt-4">
        <h2><?php echo Text::_('COM_KAARBOOKING_ADD_PAPER_TYPE'); ?></h2>
        <div class="kaar-desk__fields">
            <div><label class="form-label" for="kaar-title"><?php echo Text::_('JGLOBAL_TITLE'); ?></label><input class="form-control" id="kaar-title" name="title" required maxlength="190"></div>
            <div><label class="form-label" for="kaar-code"><?php echo Text::_('COM_KAARBOOKING_PAPER_CODE'); ?></label><input class="form-control" id="kaar-code" name="code" required pattern="[a-z][a-z0-9_]{1,63}" aria-describedby="kaar-code-help"><div class="form-text" id="kaar-code-help"><?php echo Text::_('COM_KAARBOOKING_PAPER_CODE_DESC'); ?></div></div>
            <div><label class="form-label" for="kaar-for"><?php echo Text::_('COM_KAARBOOKING_PAPER_OWNER'); ?></label><select class="form-select" id="kaar-for" name="type_subject"><?php foreach (['vehicle', 'driver', 'customer'] as $subject) : ?><option value="<?php echo $subject; ?>"><?php echo Text::_('COM_KAARBOOKING_OWNER_' . strtoupper($subject)); ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="form-check mt-3"><input class="form-check-input" type="checkbox" id="kaar-required" name="required_for_compliance" value="1" checked><label class="form-check-label" for="kaar-required"><?php echo Text::_('COM_KAARBOOKING_REQUIRED_DESC'); ?></label></div>
        <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="kaar-expiry" name="expiry_required" value="1"><label class="form-check-label" for="kaar-expiry"><?php echo Text::_('COM_KAARBOOKING_NEEDS_EXPIRY_DESC'); ?></label></div>
        <button class="btn btn-primary"><?php echo Text::_('COM_KAARBOOKING_ADD_PAPER_TYPE'); ?></button>
        <?php echo HTMLHelper::_('form.token'); ?>
    </form>
</div>