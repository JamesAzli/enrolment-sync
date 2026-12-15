<?php

declare(strict_types=1);

use App\Csv\CsvParser;
use PHPUnit\Framework\TestCase;

final class CsvParserTest extends TestCase
{
    public function testItParsesTheSampleCsv(): void
    {
        $parser = new CsvParser();

        $filePath = dirname(__DIR__, 2) . '/sample/enrolments_sample.csv';

        $records = iterator_to_array($parser->parse($filePath));

        // The supplied sample contains 36 data rows.
        self::assertCount(36, $records);

        // The first data record should be on CSV line 2.
        self::assertSame(2, $records[0]['line']);

        // Required columns should be available.
        self::assertArrayHasKey('email', $records[0]['data']);
        self::assertArrayHasKey('course_code', $records[0]['data']);

        // Additional columns should also be preserved.
        self::assertArrayHasKey('notes', $records[0]['data']);
    }


    public function testItRejectsMissingRequiredHeaders(): void
    {
        $filePath = tempnam(sys_get_temp_dir(), 'csv_');

        file_put_contents(
            $filePath,
            "email,first_name,last_name\njohn@example.com,John,Doe\n"
        );

        try {
            $parser = new CsvParser();

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Missing required CSV column: course_code');

            iterator_to_array($parser->parse($filePath));
        } finally {
            unlink($filePath);
        }
    }

    public function testItRejectsDuplicateHeaders(): void
    {
        $filePath = tempnam(sys_get_temp_dir(), 'csv_');

        file_put_contents(
            $filePath,
            "email,email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at\n"
        );

        try {
            $parser = new CsvParser();

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('CSV contains duplicate column names.');

            iterator_to_array($parser->parse($filePath));
        } finally {
            unlink($filePath);
        }
    }

    public function testItRejectsEmptyCsv(): void
    {
        $filePath = tempnam(sys_get_temp_dir(), 'csv_');

        try {
            $parser = new CsvParser();

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('CSV file is empty.');

            iterator_to_array($parser->parse($filePath));
        } finally {
            unlink($filePath);
        }
    }
}
