<?php

declare(strict_types=1);

use App\Database\ConnectionFactory;
use App\Import\ImportStagingRepository;
use App\Import\StagedEnrolmentValidator;
use App\Validation\EnrolmentValidator;
use PHPUnit\Framework\TestCase;

final class StagedEnrolmentValidatorTest extends TestCase
{
    public function testItValidatesAndNormalizesStagedRows(): void
    {
        $pdo = ConnectionFactory::createFromEnvironment();

        $repository = new ImportStagingRepository($pdo);

        $validator = new StagedEnrolmentValidator(
            $repository,
            new EnrolmentValidator()
        );

        $batchId = $repository->createBatch('validation-test.csv');

        try {
            $repository->insertRows($batchId, [
                [
                    'line' => 2,
                    'data' => [
                        'email' => ' JOHN@EXAMPLE.COM ',
                        'first_name' => ' john ',
                        'last_name' => ' DOE ',
                        'course_code' => 'math101',
                        'role' => 'student',
                        'starts_at' => '2026-01-01T09:00:00',
                        'ends_at' => '2026-01-01T10:00:00',
                        'status' => 'active',
                        'source_updated_at' => '2025-12-01T09:00:00',
                    ],
                ],
                [
                    'line' => 3,
                    'data' => [
                        'email' => 'invalid-email',
                        'first_name' => 'Jane',
                        'last_name' => 'Doe',
                        'course_code' => 'math101',
                        'role' => 'student',
                        'starts_at' => '2026-01-01T09:00:00',
                        'ends_at' => '2026-01-01T10:00:00',
                        'status' => 'active',
                        'source_updated_at' => '2025-12-01T09:00:00',
                    ],
                ],
            ]);

            $validator->validate($batchId);

            $statement = $pdo->prepare(
                'SELECT line_number, data, action, reason
                 FROM import_rows
                 WHERE batch_id = :batch_id
                 ORDER BY line_number ASC'
            );

            $statement->execute([
                'batch_id' => $batchId,
            ]);

            $rows = $statement->fetchAll();

            self::assertCount(2, $rows);

            // Valid row remains unclassified.
            self::assertNull($rows[0]['action']);
            self::assertNull($rows[0]['reason']);

            $validData = json_decode(
                $rows[0]['data'],
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            self::assertSame('john@example.com', $validData['email']);
            self::assertSame('John', $validData['first_name']);
            self::assertSame('Doe', $validData['last_name']);

            // Invalid row is marked as skipped.
            self::assertSame('skip', $rows[1]['action']);
            self::assertSame('invalid_email', $rows[1]['reason']);
        } finally {
            $statement = $pdo->prepare(
                'DELETE FROM import_batches WHERE id = :id'
            );

            $statement->execute([
                'id' => $batchId,
            ]);
        }
    }
}
