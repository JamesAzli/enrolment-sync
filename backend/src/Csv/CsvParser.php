<?php

declare(strict_types=1);

namespace App\Csv;

use Generator;
use RuntimeException;

final class CsvParser
{
    private const REQUIRED_HEADERS = [
        'email',
        'first_name',
        'last_name',
        'course_code',
        'role',
        'starts_at',
        'ends_at',
        'status',
        'source_updated_at',
    ];

    /**
     * Read a CSV file and yield its records one at a time.
     *
     * @return Generator<int, array{line: int, data: array<string, ?string>}>
     */
    public function parse(string $filePath): Generator
    {
        $file = fopen($filePath, 'r');

        if ($file === false) {
            throw new RuntimeException('Unable to open CSV file.');
        }

        try {
            $headers = fgetcsv($file, null, ',', '"', '');

            if ($headers === false || $headers === [null]) {
                throw new RuntimeException('CSV file is empty.');
            }

            $headers = array_map(
                static fn ($header): string => trim((string) $header),
                $headers
            );

            foreach (self::REQUIRED_HEADERS as $requiredHeader) {
                if (!in_array($requiredHeader, $headers, true)) {
                    throw new RuntimeException(
                        sprintf('Missing required CSV column: %s', $requiredHeader)
                    );
                }
            }

            if (count($headers) !== count(array_unique($headers))) {
                throw new RuntimeException('CSV contains duplicate column names.');
            }

            $line = 1;

            while (($row = fgetcsv($file, null, ',', '"', '')) !== false) {
                $line++;

                // Ignore completely blank rows.
                if ($row === [null]) {
                    continue;
                }

                if (count($row) !== count($headers)) {
                    yield [
                        'line' => $line,
                        'data' => [],
                        'error' => 'Column count does not match CSV header.',
                    ];

                    continue;
                }

                $data = array_combine($headers, $row);

                yield [
                    'line' => $line,
                    'data' => $data,
                ];
            }
        } finally {
            fclose($file);
        }
    }
}
