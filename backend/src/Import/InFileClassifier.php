<?php

declare(strict_types=1);

namespace App\Import;

final class InFileClassifier
{
    /**
     * Classify valid records for duplicates and role conflicts.
     *
     * @param array<int, array{
     *     line: int,
     *     data: array<string, mixed>
     * }> $records
     *
     * @return array<int, array{
     *     line: int,
     *     action: string,
     *     reason: string
     * }>
     */
    public function classify(array $records): array
    {
        $groups = [];

        foreach ($records as $index => $record) {
            $data = $record['data'];

            $key = $data['email'] . '|' . $data['course_code'];

            $groups[$key][] = [
                'index' => $index,
                'line' => $record['line'],
                'role' => $data['role'],
                'source_updated_at' => $data['source_updated_at'],
            ];
        }

        $results = [];

        foreach ($records as $index => $record) {
            $data = $record['data'];

            $key = $data['email'] . '|' . $data['course_code'];
            $group = $groups[$key];

            $roles = array_unique(
                array_column($group, 'role')
            );

            if (count($roles) > 1) {
                $results[$index] = [
                    'line' => $record['line'],
                    'action' => 'conflict',
                    'reason' => 'role_conflict_in_file',
                ];

                continue;
            }

            if ($group[0]['index'] !== $index) {
                $firstUpdatedAt = $group[0]['source_updated_at'];
                $currentUpdatedAt = $data['source_updated_at'];

                $isStale = $currentUpdatedAt < $firstUpdatedAt;

                $results[$index] = [
                    'line' => $record['line'],
                    'action' => 'skip',
                    'reason' => $isStale
                        ? 'stale_source'
                        : 'duplicate_in_file',
                ];

                continue;
            }

            $results[$index] = [
                'line' => $record['line'],
                'action' => 'create',
                'reason' => 'ok',
            ];
        }

        ksort($results);

        return array_values($results);
    }
}
