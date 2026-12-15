<?php

declare(strict_types=1);

use App\Database\ConnectionFactory;
use App\Import\ImportApplyService;
use App\Import\ImportStagingRepository;
use PHPUnit\Framework\TestCase;

final class ImportApplyServiceTest extends TestCase
{
    private PDO $pdo;
    private ImportStagingRepository $repository;
    private ImportApplyService $service;
    private int $batchId;
    private string $emailPrefix;

    protected function setUp(): void
    {
        $this->pdo = ConnectionFactory::createFromEnvironment();
        $this->repository = new ImportStagingRepository($this->pdo);
        $this->service = new ImportApplyService($this->repository);

        $this->batchId = $this->repository->createBatch(
            'apply-service-test.csv'
        );

        $this->repository->updateBatchStatus(
            $this->batchId,
            'previewed'
        );

        $this->emailPrefix = 'apply-test-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        if (isset($this->batchId)) {
            $deleteBatch = $this->pdo->prepare(
                'DELETE FROM import_batches WHERE id = :batch_id'
            );

            $deleteBatch->execute([
                'batch_id' => $this->batchId,
            ]);
        }

        if (isset($this->emailPrefix)) {
            $deleteEnrolments = $this->pdo->prepare(
                'DELETE FROM enrolments WHERE email LIKE :email'
            );

            $deleteEnrolments->execute([
                'email' => $this->emailPrefix . '%',
            ]);
        }
    }

    public function testAppliesCreateAndUpdateButIgnoresSkippedRows(): void
    {
        $existingEmail = $this->emailPrefix . '-existing@example.com';
        $newEmail = $this->emailPrefix . '-new@example.com';
        $skippedEmail = $this->emailPrefix . '-skipped@example.com';

        // Insert an existing enrolment.
        $existing = $this->pdo->prepare(
            <<<'SQL'
            INSERT INTO enrolments (
                email,
                first_name,
                last_name,
                course_code,
                role,
                starts_at,
                ends_at,
                status,
                source_updated_at
            )
            VALUES (
                :email,
                'Old',
                'Name',
                'MATH101',
                'student',
                '2026-01-01T00:00:00Z',
                '2026-12-31T00:00:00Z',
                'active',
                '2026-01-01T00:00:00Z'
            )
            SQL
        );

        $existing->execute(['email' => $existingEmail]);

        // Stage a new enrolment.
        $this->insertStagedRow(1, [
            'email' => $newEmail,
            'first_name' => 'New',
            'last_name' => 'Student',
            'course_code' => 'SCI101',
            'role' => 'student',
            'starts_at' => '2026-01-01T00:00:00+00:00',
            'ends_at' => '2026-12-31T00:00:00+00:00',
            'status' => 'active',
            'source_updated_at' => '2026-02-01T00:00:00+00:00',
        ], 'create', 'ok');

        // Stage an update to the existing enrolment.
        $this->insertStagedRow(2, [
            'email' => $existingEmail,
            'first_name' => 'Updated',
            'last_name' => 'Student',
            'course_code' => 'MATH101',
            'role' => 'student',
            'starts_at' => '2026-01-01T00:00:00+00:00',
            'ends_at' => '2026-12-31T00:00:00+00:00',
            'status' => 'active',
            'source_updated_at' => '2026-03-01T00:00:00+00:00',
        ], 'update', 'ok');

        // Stage a skipped row. It must not be applied.
        $this->insertStagedRow(3, [
            'email' => $skippedEmail,
            'first_name' => 'Skipped',
            'last_name' => 'Student',
            'course_code' => 'ENG101',
            'role' => 'student',
            'starts_at' => '2026-01-01T00:00:00+00:00',
            'ends_at' => '2026-12-31T00:00:00+00:00',
            'status' => 'active',
            'source_updated_at' => '2026-03-01T00:00:00+00:00',
        ], 'skip', 'stale_source');

        // Apply the staged changes.
        $this->service->apply($this->batchId);

        // Verify the new enrolment was created.
        $newRecord = $this->findEnrolment($newEmail);

        self::assertNotFalse($newRecord);
        self::assertSame('New', $newRecord['first_name']);

        // Verify the existing enrolment was updated.
        $updatedRecord = $this->findEnrolment($existingEmail);

        self::assertNotFalse($updatedRecord);
        self::assertSame('Updated', $updatedRecord['first_name']);

        // Verify the skipped enrolment was not created.
        $skippedRecord = $this->findEnrolment($skippedEmail);

        self::assertFalse($skippedRecord);
    }

    private function insertStagedRow(
        int $line,
        array $data,
        string $action,
        string $reason
    ): void {
        $statement = $this->pdo->prepare(
            <<<'SQL'
            INSERT INTO import_rows (
                batch_id,
                line_number,
                data,
                action,
                reason
            )
            VALUES (
                :batch_id,
                :line_number,
                CAST(:data AS JSONB),
                :action,
                :reason
            )
            SQL
        );

        $statement->execute([
            'batch_id' => $this->batchId,
            'line_number' => $line,
            'data' => json_encode($data, JSON_THROW_ON_ERROR),
            'action' => $action,
            'reason' => $reason,
        ]);
    }

    private function findEnrolment(string $email): array|false
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM enrolments WHERE email = :email'
        );

        $statement->execute(['email' => $email]);

        return $statement->fetch();
    }

    public function testOlderSourceDoesNotOverwriteNewerEnrolment(): void
    {
        $email = $this->emailPrefix . '-stale@example.com';

        // Existing database record has a newer timestamp.
        $insert = $this->pdo->prepare(
            <<<'SQL'
        INSERT INTO enrolments (
            email,
            first_name,
            last_name,
            course_code,
            role,
            starts_at,
            ends_at,
            status,
            source_updated_at
        )
        VALUES (
            :email,
            'Newer',
            'Student',
            'MATH101',
            'student',
            '2026-01-01T00:00:00Z',
            '2026-12-31T00:00:00Z',
            'active',
            '2026-06-01T00:00:00Z'
        )
        SQL
        );

        $insert->execute(['email' => $email]);

        // Incoming CSV record has an older timestamp.
        $this->insertStagedRow(1, [
            'email' => $email,
            'first_name' => 'Older',
            'last_name' => 'Student',
            'course_code' => 'MATH101',
            'role' => 'student',
            'starts_at' => '2026-01-01T00:00:00+00:00',
            'ends_at' => '2026-12-31T00:00:00+00:00',
            'status' => 'active',
            'source_updated_at' => '2026-03-01T00:00:00+00:00',
        ], 'update', 'ok');

        $this->service->apply($this->batchId);

        $record = $this->findEnrolment($email);

        self::assertNotFalse($record);
        self::assertSame('Newer', $record['first_name']);
        self::assertSame(
            '2026-06-01 00:00:00+00',
            $record['source_updated_at']
        );
    }

    public function testSuccessfulApplyMarksBatchAsApplied(): void
    {
        $this->service->apply($this->batchId);

        $statement = $this->pdo->prepare(
            'SELECT status FROM import_batches WHERE id = :batch_id'
        );

        $statement->execute([
            'batch_id' => $this->batchId,
        ]);

        self::assertSame('applied', $statement->fetchColumn());
    }

    public function testCannotApplySameBatchTwice(): void
    {
        $this->service->apply($this->batchId);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(
            'Only previewed import batches can be applied.'
        );

        $this->service->apply($this->batchId);
    }
}
