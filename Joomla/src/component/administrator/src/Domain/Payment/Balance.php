<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Domain\Payment;

defined('_JEXEC') or die;

use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;

/** What one booking costs, what was paid and refunded, and what is still to pay. All amounts are minor units. */
final class Balance
{
    /** The provider does not accept smaller online payments or refunds. */
    public const SMALLEST_ONLINE = 100;

    /** The office has accepted the payment, so what is left can be paid at any time. */
    private const LIVE = ['paid_pending_confirmation', 'confirmed', 'allocated', 'in_progress', 'completed'];

    public function __construct(
        public readonly int $total,
        public readonly int $deposit = 0,
        public readonly int $paid = 0,
        public readonly int $refunded = 0,
        public readonly int $reduction = 0
    ) {
    }

    /** @param array<string, mixed> $booking */
    public static function of(array $booking): self
    {
        return new self(...array_map(
            static fn (string $column): int => Money::toMinor((string) $booking[$column]),
            ['total_amount', 'deposit_amount', 'amount_paid', 'amount_refunded', 'price_reduction']
        ));
    }

    /** Whole rupees, never more than the price. Zero means that the full price is due before the booking is confirmed. */
    public static function depositFor(int $total, float $percent): int
    {
        if ($percent <= 0 || $percent >= 100) {
            return 0;
        }

        $deposit = max(self::SMALLEST_ONLINE, (int) round($total * $percent / 10000) * 100);

        return $deposit < $total ? $deposit : 0;
    }

    public function price(): int
    {
        return max(0, $this->total - $this->reduction);
    }

    /** Payments minus refunds. */
    public function kept(): int
    {
        return $this->paid - $this->refunded;
    }

    public function due(): int
    {
        return max(0, $this->price() - $this->kept());
    }

    /** What the customer paid above the price. */
    public function extra(): int
    {
        return max(0, $this->kept() - $this->price());
    }

    /** What is missing before the office may confirm: the rest of the deposit, or of the price when there is no deposit. */
    public function dueToConfirm(): int
    {
        return max(0, ($this->deposit > 0 ? min($this->deposit, $this->price()) : $this->price()) - $this->kept());
    }

    public function status(): string
    {
        return match (true) {
            $this->paid <= 0 => 'unpaid',
            $this->kept() <= 0 => 'refunded',
            $this->kept() >= $this->price() => 'paid',
            $this->refunded > 0 => 'part_refunded',
            default => 'part_paid',
        };
    }

    /** The balance of a booking that ended is not collected. */
    public static function collects(string $status): bool
    {
        return $status === 'pending_payment' || in_array($status, self::LIVE, true);
    }

    /**
     * The amounts a customer can choose to pay now, the usual one first.
     *
     * @param array<string, mixed> $booking
     * @param array<string, mixed>|null $quote
     * @return array<string, int> "deposit", "full" or "balance" with its amount
     */
    public static function choices(array $booking, ?array $quote, string $nowUtc): array
    {
        $balance = self::of($booking);
        $waiting = $booking['status'] === 'pending_payment';

        if (!self::collects((string) $booking['status']) || $booking['attention_code'] === 'cancel_requested' || ($waiting && $quote && $quote['expires_at'] < $nowUtc)) {
            return [];
        }

        $first = $waiting ? $balance->dueToConfirm() : 0;
        $rest = $balance->kept() > 0 ? 'balance' : 'full';
        $choices = $first > 0 && $first < $balance->due() ? ['deposit' => $first, $rest => $balance->due()] : [$rest => $balance->due()];

        return array_filter($choices, static fn (int $minor): bool => $minor >= self::SMALLEST_ONLINE);
    }
}
