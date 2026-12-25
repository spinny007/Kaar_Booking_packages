<?php

declare(strict_types=1);

namespace KaarBooking\Tests\Unit;

use KaarBooking\Component\KaarBooking\Administrator\Domain\Compliance\ComplianceEvaluator;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/src/component/administrator/src/Domain/Compliance/ComplianceResult.php';
require_once dirname(__DIR__, 2) . '/src/component/administrator/src/Domain/Compliance/ComplianceEvaluator.php';

final class ComplianceEvaluatorTest extends TestCase
{
    private ComplianceEvaluator $evaluator;
    private \DateTimeImmutable $today;

    protected function setUp(): void
    {
        $this->evaluator = new ComplianceEvaluator();
        $this->today = new \DateTimeImmutable('2026-10-18');
    }

    public function testNoConfiguredRequirementsRemainPending(): void
    {
        self::assertSame('pending', $this->evaluator->evaluate([], [], $this->today, 30)->status);
    }

    public function testMissingRequiredDocumentBlocksResource(): void
    {
        $result = $this->evaluator->evaluate(['licence', 'address'], [$this->document('licence', null)], $this->today, 30);

        self::assertSame('non_compliant', $result->status);
        self::assertSame(['address'], $result->missing);
        self::assertTrue($result->isBlocked());
    }

    public function testExpiredDocumentBlocksResource(): void
    {
        $result = $this->evaluator->evaluate(['licence'], [$this->document('licence', '2026-10-17')], $this->today, 30);

        self::assertSame(['licence'], $result->expired);
        self::assertSame('non_compliant', $result->status);
    }

    public function testDocumentExpiringOnBoundaryIsReported(): void
    {
        $result = $this->evaluator->evaluate(['licence'], [$this->document('licence', '2026-11-17')], $this->today, 30);

        self::assertSame('expiring', $result->status);
        self::assertSame(['licence'], $result->expiring);
        self::assertFalse($result->isBlocked());
    }

    public function testLaterReplacementSupersedesExpiredVersionForEligibility(): void
    {
        $result = $this->evaluator->evaluate(
            ['licence'],
            [$this->document('licence', '2026-10-01'), $this->document('licence', '2027-10-18')],
            $this->today,
            30
        );

        self::assertSame('verified', $result->status);
        self::assertSame([], $result->expired);
    }

    public function testDeletedAndRejectedDocumentsDoNotSatisfyRequirement(): void
    {
        $deleted = $this->document('licence', '2027-10-18');
        $deleted['deleted_at'] = '2026-10-18 08:00:00';
        $rejected = $this->document('licence', '2027-10-18');
        $rejected['status'] = 'rejected';

        $result = $this->evaluator->evaluate(['licence'], [$deleted, $rejected], $this->today, 30);

        self::assertSame('non_compliant', $result->status);
        self::assertSame(['licence'], $result->missing);
    }

    /** @return array{document_type:string,status:string,expiry_date:?string,deleted_at:?string} */
    private function document(string $type, ?string $expiry): array
    {
        return ['document_type' => $type, 'status' => 'verified', 'expiry_date' => $expiry, 'deleted_at' => null];
    }
}
