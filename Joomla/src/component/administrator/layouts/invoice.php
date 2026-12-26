<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;
use KaarBooking\Component\KaarBooking\Administrator\View\Ui;

/** @var array<string, mixed> $displayData The saved invoice. The website and the administrator show the same page. */
$i = $displayData;
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$money = static fn (int $minor): string => $e(Money::format($minor, (string) $i['currency']));
$date = static fn (string $value): string => (new \DateTimeImmutable($value))->format('j F Y');
$logo = Ui::companyLogo(ComponentHelper::getParams('com_kaarbooking'));
?>
<article class="kaar-booking kaar-booking__trip kaar-booking__invoice">
    <header>
        <?php if ($logo !== '') : ?><img class="kaar-booking__logo" src="<?php echo $e($logo); ?>" alt="<?php echo $e($i['seller']['name']); ?>"><?php endif; ?>
        <h1><?php echo Text::sprintf('COM_KAARBOOKING_INVOICE_N', $e($i['number'])); ?></h1>
        <p><?php echo $e($date($i['issuedOn'])); ?></p>
    </header>
    <div class="kaar-booking__parties">
        <?php foreach (['seller', 'buyer'] as $party) : ?>
            <section>
                <h2><?php echo Text::_('COM_KAARBOOKING_INVOICE_' . strtoupper($party)); ?></h2>
                <p><strong><?php echo $e($i[$party]['name']); ?></strong><?php echo $i[$party]['address'] !== '' ? '<br>' . nl2br($e($i[$party]['address'])) : ''; ?><?php echo $i[$party]['taxId'] !== '' ? '<br>' . Text::sprintf('COM_KAARBOOKING_INVOICE_TAX_ID', $e($i[$party]['taxId'])) : ''; ?></p>
            </section>
        <?php endforeach; ?>
    </div>
    <p><?php echo $e($i['trip']['origin']); ?><?php echo $i['trip']['destination'] !== '' ? ' – ' . $e($i['trip']['destination']) : ''; ?>, <?php echo $e($date($i['trip']['departure'])); ?><br><?php echo Text::sprintf('COM_KAARBOOKING_INVOICE_BOOKING', $e($i['trip']['reference'])); ?><?php echo $i['serviceCode'] !== '' ? '<br>' . Text::sprintf('COM_KAARBOOKING_INVOICE_SERVICE_CODE', $e($i['serviceCode'])) : ''; ?></p>
    <table class="kaar-booking__amounts">
        <thead><tr><th scope="col"><?php echo Text::_('COM_KAARBOOKING_INVOICE_ITEM'); ?></th><th scope="col"><?php echo Text::_('COM_KAARBOOKING_INVOICE_AMOUNT'); ?></th></tr></thead>
        <tbody>
            <?php foreach ($i['lines'] as $line) : ?><tr><th scope="row"><?php echo $line['title'] !== '' ? $e($line['title']) : Text::_('COM_KAARBOOKING_INVOICE_LINE_' . strtoupper($line['code'])); ?></th><td><?php echo $money((int) $line['amountMinor']); ?></td></tr><?php endforeach; ?>
        </tbody>
        <tfoot>
            <?php if ($i['taxMinor'] > 0) : ?>
                <tr><th scope="row"><?php echo Text::_('COM_KAARBOOKING_INVOICE_TAXABLE'); ?></th><td><?php echo $money((int) $i['taxableMinor']); ?></td></tr>
                <tr><th scope="row"><?php echo Text::sprintf('COM_KAARBOOKING_INVOICE_TAX', $e($i['taxPercent'] + 0)); ?></th><td><?php echo $money((int) $i['taxMinor']); ?></td></tr>
            <?php endif; ?>
            <tr><th scope="row"><?php echo Text::_('COM_KAARBOOKING_INVOICE_TOTAL'); ?></th><td><strong><?php echo $money((int) $i['totalMinor']); ?></strong></td></tr>
        </tfoot>
    </table>
    <?php if ($i['note'] !== '') : ?><p><?php echo nl2br($e($i['note'])); ?></p><?php endif; ?>
    <div><button class="kaar-booking__secondary" type="button" data-kaar-print hidden><?php echo Text::_('COM_KAARBOOKING_INVOICE_PRINT'); ?></button></div>
</article>
