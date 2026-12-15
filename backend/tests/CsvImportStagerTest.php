<?php

declare(strict_types=1);

use App\Csv\CsvParser;
use App\Database\ConnectionFactory;
use App\Import\CsvImportStager;
use App\Import\ImportStagingRepository;
use PHPUnit\Framework\TestCase;

final class CsvImportStagerTest extends TestCase
{
    public function testItStagesTheSampleCsv(): void
    {
        $pdo = ConnectionFactory::createFromEnvironment();

        $repository = new ImportStagingRepository($pdo);
        $stager = new CsvImportStager(
            new CsvParser(),
            $repository
        );

        $filePath = dirname(__DIR__, 2)
            . '/sample/enrolments_sample.csv';

        $batchId = $stager->stage($filePath);

        try {
            $statement = $pdo->prepare(
                'SELECT COUNT(*)
                 FROM import_rows
                 WHERE batch_id = :batch_id'
            );

            $statement->execute([
                'batch_id' => $batchId,
            ]);

            self::assertSame(36, (int) $statement->fetchColumn());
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
