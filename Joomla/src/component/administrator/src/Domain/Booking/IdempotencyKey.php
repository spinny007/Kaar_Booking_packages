<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Domain\Booking;

defined('_JEXEC') or die;

/** Recognises a request that a client sends again because it never saw the answer. */
final class IdempotencyKey
{
    private function __construct(public readonly string $hash, public readonly string $requestHash)
    {
    }

    /** @param array<string, mixed> $request The decoded request body */
    public static function from(string $header, int $userId, array $request): self
    {
        if (preg_match('/^[\x21-\x7E]{8,128}$/D', $header) !== 1) {
            throw new \InvalidArgumentException('Idempotency-Key must have 8 to 128 visible characters without spaces.');
        }

        // The user is part of the key, so two customers can never see each other's booking by using the same text.
        return new self(hash('sha256', $userId . '|' . $header), hash('sha256', json_encode(self::sorted($request), JSON_THROW_ON_ERROR)));
    }

    /** @param array<string, mixed> $booking */
    public function assertSameRequest(array $booking): void
    {
        if (!hash_equals((string) $booking['request_hash'], $this->requestHash)) {
            throw new IdempotencyKeyReused('This Idempotency-Key was already used for a different request.');
        }
    }

    /** The order of the fields in a JSON object has no meaning; the order of a list does. */
    private static function sorted(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if (!array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::sorted(...), $value);
    }
}
