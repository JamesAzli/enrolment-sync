<?php

declare(strict_types=1);

use App\Import\InFileClassifier;
use PHPUnit\Framework\TestCase;

final class InFileClassifierTest extends TestCase
{
    private function enrolment(
        int $line,
        string $role = 'student',
        string $updatedAt = '2026-05-10T00:00:00+00:00'
    ): array {
        return [
            'line' => $line,
            'data' => [
                'email' => 'john@example.com',
                'course_code' => 'MATH101',
                'role' => $role,
                'source_updated_at' => new DateTimeImmutable($updatedAt),
            ],
        ];
    }

    public function testItKeepsTheFirstDuplicateAndSkipsLaterRows(): void
    {
        $classifier = new InFileClassifier();

        $results = $classifier->classify([
            $this->enrolment(2),
            $this->enrolment(3),
        ]);

        self::assertSame([
            [
                'line' => 2,
                'action' => 'create',
                'reason' => 'ok',
            ],
            [
                'line' => 3,
                'action' => 'skip',
                'reason' => 'duplicate_in_file',
            ],
        ], $results);
    }

    public function testItSkipsLaterRowsWithOlderSourceTimestamp(): void
    {
        $classifier = new InFileClassifier();

        $results = $classifier->classify([
            $this->enrolment(2, 'student', '2026-05-10T00:00:00+00:00'),
            $this->enrolment(3, 'student', '2026-05-01T00:00:00+00:00'),
        ]);

        self::assertSame('create', $results[0]['action']);
        self::assertSame('skip', $results[1]['action']);
        self::assertSame('stale_source', $results[1]['reason']);
    }

    public function testItMarksEveryRowAsConflictWhenRolesDiffer(): void
    {
        $classifier = new InFileClassifier();

        $results = $classifier->classify([
            $this->enrolment(2, 'student'),
            $this->enrolment(3, 'teacher'),
        ]);

        foreach ($results as $result) {
            self::assertSame('conflict', $result['action']);
            self::assertSame('role_conflict_in_file', $result['reason']);
        }
    }
}
