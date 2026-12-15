<?php

declare(strict_types=1);

use App\Database\ConnectionFactory;
use App\Import\ImportStagingRepository;
use PHPUnit\Framework\TestCase;

final class ImportStagingRepositoryTest extends TestCase
{
    public function testItCreatesBatchAndInsertsRows(): void
    {
        $pdo = ConnectionFactory::createFromEnvironment();
        $repository = new ImportStagingRepository($pdo);

        $batchId = null;

        try {
            // Create an import batch.
            $batchId = $repository->createBatch('test-enrolments.csv');

            self::assertGreaterThan(0, $batchId);

            // Insert a sample CSV row.
            $repository->insertRows($batchId, [
                [
                    'line' => 2,
                    'data' => [
                        'email' => 'john@example.com',
                        'first_name' => 'John',
                        'last_name' => 'Doe',
                        'course_code' => 'MATH101',
                        'role' => 'student',
                    ],
                ],
            ]);

            // Retrieve the staged row.
            $statement = $pdo->prepare(
                'SELECT line_number, data
                 FROM import_rows
                 WHERE batch_id = :batch_id'
            );

            $statement->execute([
                'batch_id' => $batchId,
            ]);

            $row = $statement->fetch();

            self::assertIsArray($row);
            self::assertSame(2, (int) $row['line_number']);

            $data = json_decode(
                $row['data'],
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            self::assertSame('john@example.com', $data['email']);
            self::assertSame('MATH101', $data['course_code']);
        } finally {
            // Remove test data.
            if ($batchId !== null) {
                $statement = $pdo->prepare(
                    'DELETE FROM import_batches WHERE id = :id'
                );

                $statement->execute([
                    'id' => $batchId,
                ]);
            }
        }
    }
}
