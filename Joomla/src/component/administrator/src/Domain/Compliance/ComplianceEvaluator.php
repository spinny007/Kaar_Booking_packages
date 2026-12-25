<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Domain\Compliance;

defined('_JEXEC') or die;

final class ComplianceEvaluator
{
    /**
     * @param list<string> $requiredTypes
     * @param list<array{document_type:string,status:string,expiry_date:?string,deleted_at:?string}> $documents
     */
    public function evaluate(
        array $requiredTypes,
        array $documents,
        \DateTimeImmutable $today,
        int $warningDays
    ): ComplianceResult {
        $requiredTypes = array_values(array_unique(array_filter(array_map('strval', $requiredTypes))));

        if ($requiredTypes === []) {
            return new ComplianceResult('pending', [], [], []);
        }

        $warningDate = $today->setTime(0, 0)->modify('+' . max(0, $warningDays) . ' days');
        $today = $today->setTime(0, 0);
        $missing = [];
        $expired = [];
        $expiring = [];

        foreach ($requiredTypes as $type) {
            $candidates = array_values(array_filter(
                $documents,
                static fn (array $document): bool => (string) ($document['document_type'] ?? '') === $type
                    && empty($document['deleted_at'])
                    && in_array((string) ($document['status'] ?? ''), ['verified', 'expiring', 'expired'], true)
            ));

            if ($candidates === []) {
                $missing[] = $type;
                continue;
            }

            $validExpiry = null;
            $hasExpired = false;

            foreach ($candidates as $document) {
                $expiryValue = trim((string) ($document['expiry_date'] ?? ''));

                if ($expiryValue === '') {
                    $validExpiry = false;
                    break;
                }

                $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d', $expiryValue);

                if (!$expiry) {
                    continue;
                }

                if ($expiry < $today) {
                    $hasExpired = true;
                    continue;
                }

                if ($validExpiry === null || ($validExpiry instanceof \DateTimeImmutable && $expiry > $validExpiry)) {
                    $validExpiry = $expiry;
                }
            }

            if ($validExpiry === null) {
                if ($hasExpired) {
                    $expired[] = $type;
                } else {
                    $missing[] = $type;
                }

                continue;
            }

            if ($validExpiry instanceof \DateTimeImmutable && $validExpiry <= $warningDate) {
                $expiring[] = $type;
            }
        }

        $status = $missing !== [] || $expired !== [] ? 'non_compliant' : ($expiring !== [] ? 'expiring' : 'verified');

        return new ComplianceResult($status, $missing, $expired, $expiring);
    }
}
