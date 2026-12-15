<?php

declare(strict_types=1);

use App\Database\ConnectionFactory;
use App\Import\ImportStagingRepository;
use PHPUnit\Framework\TestCase;

final class EnrolmentComparisonTest extends TestCase
{
    public function testItComparesStagedRowsWithExistingEnrolments(): void
    {
        $pdo = ConnectionFactory::createFromEnvironment();
        $repository = new ImportStagingRepository($pdo);

        $batchId = $repository->createBatch('comparison-test.csv');

        $emails = [
            'create-test@example.com',
            'update-test@example.com',
            'unchanged-test@example.com',
            'stale-test@example.com',
        ];

        try {
            // Insert existing enrolments.
            $insert = $pdo->prepare(
                'INSERT INTO enrolments (
                    email, first_name, last_name, course_code,
                    role, starts_at, ends_at, status, source_updated_at
                ) VALUES (
                    :email, :first_name, :last_name, :course_code,
                    :role, :starts_at, :ends_at, :status, :source_updated_at
                )'
            );

            $existingRecords = [
                [
                    'email' => $emails[1],
                    'first_name' => 'John',
                    'last_name' => 'Doe',
                    'course_code' => 'MATH101',
                    'role' => 'student',
                    'starts_at' => '2026-01-01T00:00:00+00:00',
                    'ends_at' => '2026-06-01T00:00:00+00:00',
                    'status' => 'active',
                    'source_updated_at' => '2026-01-01T00:00:00+00:00',
                ],
                [
                    'email' => $emails[2],
                    'first_name' => 'Jane',
                    'last_name' => 'Smith',
                    'course_code' => 'SCI101',
                    'role' => 'student',
                    'starts_at' => '2026-01-01T00:00:00+00:00',
                    'ends_at' => '2026-06-01T00:00:00+00:00',
                    'status' => 'active',
                    'source_updated_at' => '2026-01-02T00:00:00+00:00',
                ],
                [
                    'email' => $emails[3],
                    'first_name' => 'Peter',
                    'last_name' => 'Brown',
                    'course_code' => 'ENG101',
                    'role' => 'student',
                    'starts_at' => '2026-01-01T00:00:00+00:00',
                    'ends_at' => '2026-06-01T00:00:00+00:00',
                    'status' => 'active',
                    'source_updated_at' => '2026-01-03T00:00:00+00:00',
                ],
            ];

            foreach ($existingRecords as $record) {
                $insert->execute($record);
            }

            // Insert incoming staged records.
            $repository->insertRows($batchId, [
                [
                    'line' => 2,
                    'data' => [
                        'email' => $emails[0],
                        'first_name' => 'Alex',
                        'last_name' => 'Green',
                        'course_code' => 'BIO101',
                        'role' => 'student',
                        'starts_at' => '2026-01-01T00:00:00+00:00',
                        'ends_at' => '2026-06-01T00:00:00+00:00',
                        'status' => 'active',
                        'source_updated_at' => '2026-01-04T00:00:00+00:00',
                    ],
                ],
                [
                    'line' => 3,
                    'data' => [
                        'email' => $emails[1],
                        'first_name' => 'John',
                        'last_name' => 'Doe Updated',
                        'course_code' => 'MATH101',
                        'role' => 'student',
                        'starts_at' => '2026-01-01T00:00:00+00:00',
                        'ends_at' => '2026-06-01T00:00:00+00:00',
                        'status' => 'active',
                        'source_updated_at' => '2026-01-05T00:00:00+00:00',
                    ],
                ],
                [
                    'line' => 4,
                    'data' => [
                        'email' => $emails[2],
                        'first_name' => 'Jane',
                        'last_name' => 'Smith',
                        'course_code' => 'SCI101',
                        'role' => 'student',
                        'starts_at' => '2026-01-01T00:00:00+00:00',
                        'ends_at' => '2026-06-01T00:00:00+00:00',
                        'status' => 'active',
                        'source_updated_at' => '2026-01-02T00:00:00+00:00',
                    ],
                ],
                [
                    'line' => 5,
                    'data' => [
                        'email' => $emails[3],
                        'first_name' => 'Peter',
                        'last_name' => 'Brown',
                        'course_code' => 'ENG101',
                        'role' => 'student',
                        'starts_at' => '2026-01-01T00:00:00+00:00',
                        'ends_at' => '2026-06-01T00:00:00+00:00',
                        'status' => 'active',
                        'source_updated_at' => '2026-01-01T00:00:00+00:00',
                    ],
                ],
            ]);

            $repository->compareRowsWithEnrolments($batchId);

            $statement = $pdo->prepare(
                'SELECT line_number, action, reason
                 FROM import_rows
                 WHERE batch_id = :batch_id
                 ORDER BY line_number'
            );

            $statement->execute(['batch_id' => $batchId]);
            $rows = $statement->fetchAll();

            self::assertCount(4, $rows);

            self::assertSame('create', $rows[0]['action']);
            self::assertSame('ok', $rows[0]['reason']);

            self::assertSame('update', $rows[1]['action']);
            self::assertSame('ok', $rows[1]['reason']);

            self::assertSame('unchanged', $rows[2]['action']);
            self::assertSame('ok', $rows[2]['reason']);

            self::assertSame('skip', $rows[3]['action']);
            self::assertSame('stale_source', $rows[3]['reason']);
        } finally {
            $delete = $pdo->prepare(
                'DELETE FROM import_batches WHERE id = :id'
            );
            $delete->execute(['id' => $batchId]);

            $delete = $pdo->prepare(
                'DELETE FROM enrolments WHERE email = ANY(:emails)'
            );
            $delete->execute([
                'emails' => '{' . implode(',', $emails) . '}',
            ]);
        }
    }
}
