<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\Balance;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;

/** @var KaarBooking\Component\KaarBooking\Administrator\View\Booking\HtmlView $this */
$b = $this->booking;
$e = fn (mixed $value): string => $this->escape((string) $value);
$status = (string) $b['status'];
$total = Money::format(Money::toMinor((string) $b['total_amount']), (string) $b['currency']);
$steps = ['QUOTE', 'PAYMENT', 'ASSIGN', 'TRIP', 'COMPLETE'];
$step = match ($status) {
    'draft', 'pending_admin_review', 'quoted' => 0,
    'pending_payment' => 1,
    'paid_pending_confirmation', 'confirmed' => 2,
    'allocated', 'in_progress' => 3,
    'completed' => 4,
    default => -1,
};
$open = static function (string $task) use ($b): string {
    return '<form method="post" action="' . Route::_('index.php?option=com_kaarbooking&task=booking.' . $task) . '" class="kaar-desk__form">'
        . '<input type="hidden" name="id" value="' . (int) $b['id'] . '"><input type="hidden" name="version" value="' . (int) $b['version'] . '">' . HTMLHelper::_('form.token');
};
$priceForm = function (string $button) use ($open, $e): void {
    $fields = ['distanceKm', 'perKm', 'minKmPerDay', 'days', 'driverAllowance', 'baseFare', 'tolls', 'discount', 'taxPercent'];
    echo $open('quote');
    ?>
    <div class="kaar-desk__fields" data-kaar-price>
        <?php foreach ($fields as $field) : ?>
            <div>
                <label class="form-label" for="kaar-<?php echo $field; ?>"><?php echo Text::_('COM_KAARBOOKING_PRICE_' . strtoupper($field)); ?></label>
                <input class="form-control" id="kaar-<?php echo $field; ?>" name="price[<?php echo $field; ?>]" type="number" min="<?php echo $field === 'days' ? 1 : 0; ?>" step="<?php echo $field === 'days' ? 1 : '0.01'; ?>" value="<?php echo $e($this->price[$field] ?? 0); ?>">
            </div>
        <?php endforeach; ?>
        <div>
            <label class="form-label" for="kaar-hours"><?php echo Text::_('COM_KAARBOOKING_QUOTE_VALID_HOURS'); ?></label>
            <input class="form-control" id="kaar-hours" name="valid_hours" type="number" min="1" max="720" value="<?php echo $this->validHours; ?>">
        </div>
        <div>
            <label class="form-label" for="kaar-deposit"><?php echo Text::_('COM_KAARBOOKING_DEPOSIT_PERCENT'); ?></label>
            <input class="form-control" id="kaar-deposit" name="deposit_percent" type="number" min="0" max="100" step="0.01" value="<?php echo $this->depositPercent; ?>" aria-describedby="kaar-deposit-help">
            <small id="kaar-deposit-help"><?php echo Text::_('COM_KAARBOOKING_DEPOSIT_PERCENT_DESC'); ?></small>
        </div>
    </div>
    <p class="kaar-desk__total"><?php echo Text::_('COM_KAARBOOKING_PRICE_TOTAL'); ?> <output data-kaar-total></output><br><small data-kaar-deposit-line hidden><?php echo Text::_('COM_KAARBOOKING_DEPOSIT'); ?> <output data-kaar-deposit></output></small></p>
    <button class="btn btn-primary btn-lg"><?php echo $button; ?></button></form>
    <?php
};
$resourceForm = function (string $task, string $button, bool $withReason) use ($open, $e, $b): void {
    echo $open($task);

    foreach (['vehicles' => 'vehicle', 'drivers' => 'driver'] as $list => $type) {
        if ($type === 'driver' && $b['driver_mode'] === 'self_drive') {
            continue;
        }
        ?>
        <fieldset class="kaar-desk__choices">
            <legend><?php echo Text::_('COM_KAARBOOKING_CHOOSE_' . strtoupper($type)); ?></legend>
            <?php foreach ($this->options[$list] as $item) :
                $current = ($this->resources[$type] ?? 0) === (int) $item['id'];
                $blocked = (string) $item['blocked_reason'];
                $label = $type === 'vehicle' ? $item['registration_number'] : $item['display_name'];
                $detail = $type === 'vehicle' ? trim($item['make'] . ' ' . $item['model']) . ', ' . $item['type_title'] : '';
                ?>
                <label class="kaar-desk__choice<?php echo $blocked !== '' ? ' is-blocked' : ''; ?>">
                    <input type="radio" name="<?php echo $type; ?>_id" value="<?php echo (int) $item['id']; ?>" required<?php echo $blocked !== '' ? ' disabled' : ($current ? ' checked' : ''); ?>>
                    <span><strong><?php echo $e($label); ?></strong> <?php echo $e($detail); ?></span>
                    <small><?php echo $blocked !== '' ? $e($blocked) : Text::_($current ? 'COM_KAARBOOKING_CURRENT_CHOICE' : 'COM_KAARBOOKING_AVAILABLE'); ?></small>
                </label>
            <?php endforeach; ?>
            <?php if (!$this->options[$list]) : ?><p><?php echo Text::_('COM_KAARBOOKING_NO_' . strtoupper($type) . '_OPTIONS'); ?></p><?php endif; ?>
        </fieldset>
        <?php
    }

    if ($withReason) : ?>
        <label class="form-label" for="kaar-change-reason"><?php echo Text::_('COM_KAARBOOKING_CHANGE_REASON'); ?></label>
        <input class="form-control mb-3" id="kaar-change-reason" name="reason" maxlength="500" required>
    <?php endif; ?>
    <button class="btn <?php echo $withReason ? 'btn-secondary' : 'btn-primary btn-lg'; ?>"><?php echo $button; ?></button></form>
    <?php
};
$money = static fn (int $minor): string => Money::format($minor, (string) $b['currency']);
$recordForm = function (int $minor, string $class) use ($open, $e): void {
    echo $open('recordPayment');
    ?>
    <div class="kaar-desk__fields mb-3">
        <div>
            <label class="form-label" for="kaar-amount"><?php echo Text::_('COM_KAARBOOKING_AMOUNT_RECEIVED'); ?></label>
            <input class="form-control" id="kaar-amount" name="amount" type="number" min="0.01" max="<?php echo Money::toDecimal($this->balance->due()); ?>" step="0.01" value="<?php echo Money::toDecimal($minor); ?>" required>
        </div>
        <div>
            <label class="form-label" for="kaar-payment"><?php echo Text::_('COM_KAARBOOKING_MANUAL_PAYMENT_REFERENCE'); ?></label>
            <input class="form-control" id="kaar-payment" name="payment_reference" maxlength="190" required>
        </div>
    </div>
    <button class="btn <?php echo $class; ?>"><?php echo Text::_('COM_KAARBOOKING_RECORD_PAYMENT'); ?></button></form>
    <?php if ($this->link !== '') : ?>
        <label class="form-label mt-4" for="kaar-link"><?php echo Text::_('COM_KAARBOOKING_PAYMENT_LINK'); ?></label>
        <input class="form-control" id="kaar-link" readonly value="<?php echo $e($this->link); ?>" data-kaar-select>
    <?php endif;
};
$cancelStatuses = match ($status) {
    'pending_admin_review', 'paid_pending_confirmation' => ['rejected', 'cancelled'],
    'quoted', 'pending_payment', 'confirmed', 'in_progress' => ['cancelled'],
    'allocated' => ['cancelled', 'no_show'],
    default => [],
};
?>
<div class="kaar-booking kaar-desk">
    <header class="kaar-desk__header">
        <h1><?php echo $e($b['origin_text']); ?><?php echo $b['destination_text'] !== '' ? ' ' . Text::_('COM_KAARBOOKING_ROUTE_TO') . ' ' . $e($b['destination_text']) : ''; ?></h1>
        <p><?php echo $e($this->time->display((string) $b['departure_at'])); ?><?php if ($b['return_at']) : ?> – <?php echo $e($this->time->display((string) $b['return_at'])); ?><?php endif; ?> <small>(<?php echo $e($this->time->zoneName()); ?>)</small><br><small><?php echo $e($b['reference']); ?></small></p>
    </header>

    <?php if ($step >= 0) : ?>
        <ol class="kaar-desk__steps" aria-label="<?php echo Text::_('COM_KAARBOOKING_PROGRESS'); ?>">
            <?php foreach ($steps as $index => $name) : ?>
                <li class="<?php echo $index < $step ? 'is-done' : ($index === $step ? 'is-current' : ''); ?>"<?php echo $index === $step ? ' aria-current="step"' : ''; ?>><?php echo Text::_('COM_KAARBOOKING_STEP_' . $name); ?></li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>

    <?php if ($b['attention_code']) : ?>
        <div class="alert alert-warning" role="alert">
            <p><strong><?php echo $e($b['attention_details']); ?></strong></p>
            <?php if ($this->canDecide && $b['attention_code'] !== 'resource_non_compliant') : ?>
                <?php echo $open('resolveAttention'); ?>
                <label class="form-label" for="kaar-note"><?php echo Text::_('COM_KAARBOOKING_ATTENTION_NOTE'); ?></label>
                <input class="form-control mb-2" id="kaar-note" name="note" required maxlength="500">
                <button class="btn btn-secondary"><?php echo Text::_('COM_KAARBOOKING_ATTENTION_RESOLVE'); ?></button></form>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="kaar-desk__columns">
        <main>
            <section class="kaar-desk__action" aria-labelledby="kaar-action">
                <?php if ($step === 0) : ?>
                    <h2 id="kaar-action"><?php echo Text::_('COM_KAARBOOKING_SET_PRICE'); ?></h2>
                    <?php if ($this->canDecide) { $priceForm(Text::_('COM_KAARBOOKING_SEND_QUOTE')); } ?>
                <?php elseif ($status === 'pending_payment') : ?>
                    <h2 id="kaar-action"><?php echo Text::sprintf('COM_KAARBOOKING_WAITING_FOR_PAYMENT', $e($money($this->balance->dueToConfirm()))); ?></h2>
                    <?php if ($this->quote) : ?><p><?php echo Text::sprintf('COM_KAARBOOKING_QUOTE_EXPIRES', $e($this->time->display((string) $this->quote['expires_at']))); ?></p><?php endif; ?>
                    <?php if ($this->canDecide) : ?>
                        <?php $recordForm($this->balance->dueToConfirm(), 'btn-primary btn-lg'); ?>
                        <details class="mt-4"><summary><?php echo Text::_('COM_KAARBOOKING_CHANGE_PRICE'); ?></summary><?php $priceForm(Text::_('COM_KAARBOOKING_SEND_NEW_QUOTE')); ?></details>
                    <?php endif; ?>
                <?php elseif ($step === 2) : ?>
                    <h2 id="kaar-action"><?php echo Text::_('COM_KAARBOOKING_CONFIRM_ASSIGN'); ?></h2>
                    <?php if ($this->canDecide && $this->canAllocate) { $resourceForm('assign', Text::_('COM_KAARBOOKING_CONFIRM_AND_NOTIFY'), false); } ?>
                <?php elseif ($step === 3) : ?>
                    <h2 id="kaar-action"><?php echo Text::_($status === 'allocated' ? 'COM_KAARBOOKING_READY_TO_GO' : 'COM_KAARBOOKING_TRIP_RUNNING'); ?></h2>
                    <?php if ($this->balance->due() > 0) : ?><p><strong><?php echo Text::sprintf('COM_KAARBOOKING_STILL_TO_PAY_N', $e($money($this->balance->due()))); ?></strong></p><?php endif; ?>
                    <?php if ($this->canDecide) : ?>
                        <?php echo $open('changeStatus'); ?>
                        <input type="hidden" name="status" value="<?php echo $status === 'allocated' ? 'in_progress' : 'completed'; ?>">
                        <button class="btn btn-primary btn-lg"><?php echo Text::_($status === 'allocated' ? 'COM_KAARBOOKING_START_TRIP' : 'COM_KAARBOOKING_COMPLETE_TRIP'); ?></button></form>
                    <?php endif; ?>
                    <?php if ($this->canAllocate) : ?>
                        <details class="mt-4"><summary><?php echo Text::_('COM_KAARBOOKING_CHANGE_RESOURCES'); ?></summary><?php $resourceForm('reassign', Text::_('COM_KAARBOOKING_SAVE_CHANGE'), true); ?></details>
                    <?php endif; ?>
                <?php else : ?>
                    <h2 id="kaar-action"><?php echo Text::_('COM_KAARBOOKING_STATUS_' . strtoupper($status)); ?></h2>
                <?php endif; ?>
            </section>

            <?php if ($this->balance->total > 0 && ($this->payments || $step > 1)) : ?>
                <section class="kaar-desk__money" aria-labelledby="kaar-money">
                    <h2 id="kaar-money"><?php echo Text::_('COM_KAARBOOKING_PAYMENTS'); ?></h2>
                    <dl class="kaar-facts">
                        <dt><?php echo Text::_('COM_KAARBOOKING_PRICE_PACKAGE'); ?></dt><dd><?php echo $e($money($this->balance->total)); ?></dd>
                        <?php if ($this->balance->reduction > 0) : ?><dt><?php echo Text::_('COM_KAARBOOKING_PRICE_REDUCTION'); ?></dt><dd><?php echo $e($money(-$this->balance->reduction)); ?></dd><?php endif; ?>
                        <dt><?php echo Text::_('COM_KAARBOOKING_MONEY_RECEIVED'); ?></dt><dd><?php echo $e($money($this->balance->paid)); ?></dd>
                        <?php if ($this->balance->refunded > 0) : ?><dt><?php echo Text::_('COM_KAARBOOKING_MONEY_REFUNDED'); ?></dt><dd><?php echo $e($money(-$this->balance->refunded)); ?></dd><?php endif; ?>
                        <?php if ($this->balance->extra() > 0) : ?><dt><?php echo Text::_('COM_KAARBOOKING_MONEY_EXTRA'); ?></dt><dd><strong><?php echo $e($money($this->balance->extra())); ?></strong></dd>
                        <?php elseif (Balance::collects($status)) : ?><dt><?php echo Text::_('COM_KAARBOOKING_STILL_TO_PAY'); ?></dt><dd><strong><?php echo $e($money($this->balance->due())); ?></strong></dd><?php endif; ?>
                    </dl>
                    <?php if ($this->payments) : ?>
                    <ul class="kaar-rows">
                        <?php foreach ($this->payments as $payment) : $pid = (int) $payment['id']; $isOnline = $payment['provider'] === 'razorpay'; $left = Money::toMinor((string) $payment['refundable']); ?>
                            <li>
                                <strong><?php echo $e($money(Money::toMinor((string) $payment['amount']))); ?></strong>
                                <span><?php echo Text::_($isOnline ? 'COM_KAARBOOKING_PAID_ONLINE' : 'COM_KAARBOOKING_PAID_DIRECTLY'); ?>, <?php echo $e($this->time->display((string) $payment['verified_at'])); ?><br><small><?php echo $e($payment['provider_payment_id']); ?></small></span>
                                <?php if ($this->canRefund && $left > 0) : ?>
                                    <details class="kaar-desk__refund"><summary><?php echo Text::_('COM_KAARBOOKING_REFUND'); ?><span class="visually-hidden">, <?php echo $e($payment['provider_payment_id']); ?></span></summary>
                                        <?php echo $open('refund'); ?>
                                        <input type="hidden" name="payment_id" value="<?php echo $pid; ?>">
                                        <p><?php echo Text::_($isOnline ? 'COM_KAARBOOKING_REFUND_ONLINE_DESC' : 'COM_KAARBOOKING_REFUND_DIRECT_DESC'); ?></p>
                                        <div class="kaar-desk__fields mb-3">
                                            <div>
                                                <label class="form-label" for="kaar-refund-amount-<?php echo $pid; ?>"><?php echo Text::_('COM_KAARBOOKING_REFUND_AMOUNT'); ?></label>
                                                <input class="form-control" id="kaar-refund-amount-<?php echo $pid; ?>" name="amount" type="number" min="<?php echo $isOnline ? 1 : '0.01'; ?>" max="<?php echo Money::toDecimal($left); ?>" step="0.01" value="<?php echo Money::toDecimal($this->balance->extra() > 0 ? min($left, $this->balance->extra()) : $left); ?>" required>
                                            </div>
                                            <?php if (!$isOnline) : ?><div>
                                                <label class="form-label" for="kaar-refund-reference-<?php echo $pid; ?>"><?php echo Text::_('COM_KAARBOOKING_REFUND_REFERENCE'); ?></label>
                                                <input class="form-control" id="kaar-refund-reference-<?php echo $pid; ?>" name="refund_reference" maxlength="190" required>
                                            </div><?php endif; ?>
                                            <div>
                                                <label class="form-label" for="kaar-refund-reason-<?php echo $pid; ?>"><?php echo Text::_('COM_KAARBOOKING_REFUND_REASON'); ?></label>
                                                <input class="form-control" id="kaar-refund-reason-<?php echo $pid; ?>" name="reason" maxlength="500" required>
                                            </div>
                                        </div>
                                        <?php if (Balance::collects($status)) : ?>
                                            <div class="form-check mb-3">
                                                <input class="form-check-input" type="checkbox" value="1" id="kaar-refund-reduce-<?php echo $pid; ?>" name="reduce_price">
                                                <label class="form-check-label" for="kaar-refund-reduce-<?php echo $pid; ?>"><?php echo Text::_('COM_KAARBOOKING_REFUND_REDUCE'); ?></label>
                                            </div>
                                        <?php endif; ?>
                                        <button class="btn btn-danger"><?php echo Text::_($isOnline ? 'COM_KAARBOOKING_REFUND_SEND' : 'COM_KAARBOOKING_REFUND_RECORD'); ?></button></form>
                                    </details>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                        <?php foreach ($this->refunds as $refund) : ?>
                            <li>
                                <strong><?php echo $e($money(-Money::toMinor((string) $refund['amount']))); ?></strong>
                                <span><?php echo Text::_('COM_KAARBOOKING_REFUND_STATUS_' . strtoupper((string) $refund['status'])); ?>, <?php echo $e($this->time->display((string) $refund['created'])); ?><br><small><?php echo $e(trim($refund['provider_refund_id'] . ' ' . $refund['reason'])); ?></small></span>
                                <?php if ($this->canRefund && $refund['provider'] === 'razorpay' && in_array($refund['status'], ['created', 'pending'], true)) : ?>
                                    <?php echo $open('checkRefund'); ?><input type="hidden" name="refund_id" value="<?php echo (int) $refund['id']; ?>"><button class="btn btn-secondary btn-sm"><?php echo Text::_('COM_KAARBOOKING_REFUND_CHECK'); ?></button></form>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php endif; ?>
                    <?php if ($this->canDecide && $step > 1 && $this->balance->due() > 0) : ?>
                        <details><summary><?php echo Text::_('COM_KAARBOOKING_RECORD_BALANCE'); ?></summary><?php $recordForm($this->balance->due(), 'btn-secondary'); ?></details>
                    <?php endif; ?>
                    <?php if ($this->invoice) : ?>
                        <p><a class="btn btn-secondary" target="_blank" href="<?php echo Route::_('index.php?option=com_kaarbooking&view=invoice&tmpl=component&id=' . (int) $b['id']); ?>"><?php echo Text::sprintf('COM_KAARBOOKING_OPEN_INVOICE', $e($this->invoice['invoice_number'])); ?><span class="visually-hidden"> <?php echo Text::_('COM_KAARBOOKING_NEW_TAB'); ?></span></a></p>
                    <?php elseif ($status === 'completed' && $this->canDecide) : ?>
                        <details><summary><?php echo Text::_('COM_KAARBOOKING_ISSUE_INVOICE'); ?></summary>
                            <?php if (!$this->canInvoice) : ?><p><?php echo Text::_('COM_KAARBOOKING_INVOICE_SETUP'); ?></p><?php else : $billing = (array) (json_decode((string) $b['pricing_snapshot'], true)['billing'] ?? []); ?>
                                <?php echo $open('invoice'); ?>
                                <p><?php echo Text::_('COM_KAARBOOKING_ISSUE_INVOICE_DESC'); ?></p>
                                <div class="kaar-desk__fields mb-3">
                                    <?php foreach (['name' => $b['customer_name'], 'address' => implode(', ', array_filter([$billing['address'] ?? '', $billing['city'] ?? '', $billing['state'] ?? '', $billing['postalCode'] ?? ''])), 'taxId' => $billing['gstin'] ?? ''] as $field => $value) : ?>
                                        <div>
                                            <label class="form-label" for="kaar-buyer-<?php echo $field; ?>"><?php echo Text::_('COM_KAARBOOKING_BUYER_' . strtoupper($field)); ?></label>
                                            <input class="form-control" id="kaar-buyer-<?php echo $field; ?>" name="buyer[<?php echo $field; ?>]" maxlength="<?php echo ['name' => 190, 'address' => 500, 'taxId' => 30][$field]; ?>" value="<?php echo $e($value); ?>"<?php echo $field === 'name' ? ' required' : ''; ?>>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <button class="btn btn-secondary"><?php echo Text::_('COM_KAARBOOKING_ISSUE_INVOICE'); ?></button></form>
                            <?php endif; ?>
                        </details>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ($this->canDecide && $cancelStatuses) : ?>
                <details class="kaar-desk__cancel"><summary><?php echo Text::_('COM_KAARBOOKING_CANCEL_OPTIONS'); ?></summary>
                    <?php echo $open('changeStatus'); ?>
                    <label class="form-label" for="kaar-cancel-reason"><?php echo Text::_('COM_KAARBOOKING_CANCEL_REASON'); ?></label>
                    <input class="form-control mb-3" id="kaar-cancel-reason" name="reason" maxlength="500" required>
                    <?php foreach ($cancelStatuses as $next) : ?>
                        <button class="btn btn-danger" name="status" value="<?php echo $next; ?>"><?php echo Text::_('COM_KAARBOOKING_DO_' . strtoupper($next)); ?></button>
                    <?php endforeach; ?></form>
                </details>
            <?php endif; ?>
        </main>

        <aside>
            <h2><?php echo Text::_('COM_KAARBOOKING_CUSTOMER'); ?></h2>
            <p><?php echo $e($b['customer_name']); ?><br><?php echo $e($b['customer_phone']); ?><br><?php echo $e($b['customer_email']); ?></p>
            <h2><?php echo Text::_('COM_KAARBOOKING_TRIP'); ?></h2>
            <p>
                <?php echo Text::_('COM_KAARBOOKING_SERVICE_' . strtoupper((string) $b['service_type'])); ?><br>
                <?php echo Text::plural('COM_KAARBOOKING_N_PASSENGERS', (int) $b['passengers']); ?><?php echo $this->typeTitle !== '' ? ', ' . $e($this->typeTitle) : ''; ?><br>
                <?php echo Text::_($b['driver_mode'] === 'self_drive' ? 'COM_KAARBOOKING_SELF_DRIVE' : 'COM_KAARBOOKING_WITH_DRIVER'); ?>
            </p>
            <?php if ($this->assigned['vehicle'] !== '') : ?><p><strong><?php echo $e($this->assigned['vehicle']); ?></strong><br><?php echo $e($this->assigned['driver']); ?></p><?php endif; ?>
            <?php if (Money::toMinor((string) $b['total_amount']) > 0) : ?><p><strong><?php echo $e($total); ?></strong> <?php echo Text::_('COM_KAARBOOKING_PAYMENT_' . strtoupper((string) $b['payment_status'])); ?></p><?php endif; ?>
            <?php if (trim((string) $b['admin_notes']) !== '') : ?><h2><?php echo Text::_('COM_KAARBOOKING_CALL_NOTES'); ?></h2><p><?php echo nl2br($e($b['admin_notes'])); ?></p><?php endif; ?>

            <h2><?php echo Text::_('COM_KAARBOOKING_MESSAGES'); ?></h2>
            <ul class="kaar-desk__log">
                <?php $undelivered = false; foreach ($this->messages as $message) :
                    $audience = strtoupper((string) (json_decode((string) $message['payload_json'], true)['audience'] ?? ''));
                    $undelivered = $undelivered || in_array($message['status'], ['queued', 'failed', 'no_address'], true);
                    ?>
                    <li><?php echo Text::_('COM_KAARBOOKING_MESSAGE_' . strtoupper(str_replace('.', '_', (string) $message['event_type']))); ?>, <?php echo Text::_('COM_KAARBOOKING_AUDIENCE_' . $audience); ?>
                        <small><?php echo Text::_('COM_KAARBOOKING_MESSAGE_STATUS_' . strtoupper((string) $message['status'])); ?></small></li>
                <?php endforeach; ?>
            </ul>
            <?php if ($undelivered && $this->canDecide) : ?><?php echo $open('resend'); ?><button class="btn btn-secondary btn-sm"><?php echo Text::_('COM_KAARBOOKING_SEND_AGAIN'); ?></button></form><?php endif; ?>

            <h2><?php echo Text::_('COM_KAARBOOKING_HISTORY'); ?></h2>
            <ul class="kaar-desk__log">
                <?php foreach ($this->history as $entry) : ?>
                    <li><?php echo $e($entry['reason'] ?: Text::_('COM_KAARBOOKING_STATUS_' . strtoupper((string) $entry['to_status']))); ?> <small><?php echo $e($this->time->display((string) $entry['created'])); ?><?php echo $entry['actor'] ? ', ' . $e($entry['actor']) : ''; ?></small></li>
                <?php endforeach; ?>
            </ul>
        </aside>
    </div>
</div>
