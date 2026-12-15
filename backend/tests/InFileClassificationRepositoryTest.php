<?php

declare(strict_types=1);

use App\Database\ConnectionFactory;
use App\Import\ImportStagingRepository;
use PHPUnit\Framework\TestCase;

final class InFileClassificationRepositoryTest extends TestCase
{
    public function testItMarksRoleConflictsAndDuplicates(): void
    {
        $pdo = ConnectionFactory::createFromEnvironment();
        $repository = new ImportStagingRepository($pdo);

        $batchId = $repository->createBatch('classification-test.csv');

        try {
            $repository->insertRows($batchId, [
                // Same email and course, different roles.
                [
                    'line' => 2,
                    'data' => [
                        'email' => 'john@example.com',
                        'course_code' => 'MATH101',
                        'role' => 'student',
                        'source_updated_at' => '2026-01-01T00:00:00+00:00',
                    ],
                ],
                [
                    'line' => 3,
                    'data' => [
                        'email' => 'john@example.com',
                        'course_code' => 'MATH101',
                        'role' => 'teacher',
                        'source_updated_at' => '2026-01-02T00:00:00+00:00',
                    ],
                ],

                // Same email, course and role. Later row is older.
                [
                    'line' => 4,
                    'data' => [
                        'email' => 'jane@example.com',
                        'course_code' => 'SCI101',
                        'role' => 'student',
                        'source_updated_at' => '2026-01-05T00:00:00+00:00',
                    ],
                ],
                [
                    'line' => 5,
                    'data' => [
                        'email' => 'jane@example.com',
                        'course_code' => 'SCI101',
                        'role' => 'student',
                        'source_updated_at' => '2026-01-03T00:00:00+00:00',
                    ],
                ],
            ]);

            $repository->markRoleConflicts($batchId);
            $repository->markInFileDuplicates($batchId);

            $statement = $pdo->prepare(
                'SELECT line_number, action, reason
                 FROM import_rows
                 WHERE batch_id = :batch_id
                 ORDER BY line_number'
            );

            $statement->execute([
                'batch_id' => $batchId,
            ]);

            $rows = $statement->fetchAll();

            self::assertCount(4, $rows);

            // Both different-role records must be conflicts.
            self::assertSame('conflict', $rows[0]['action']);
            self::assertSame('role_conflict_in_file', $rows[0]['reason']);

            self::assertSame('conflict', $rows[1]['action']);
            self::assertSame('role_conflict_in_file', $rows[1]['reason']);

            // First duplicate remains unclassified.
            self::assertNull($rows[2]['action']);
            self::assertNull($rows[2]['reason']);

            // Older later record is stale.
            self::assertSame('skip', $rows[3]['action']);
            self::assertSame('stale_source', $rows[3]['reason']);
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
