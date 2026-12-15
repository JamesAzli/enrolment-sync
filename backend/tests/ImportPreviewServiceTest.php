<?php

declare(strict_types=1);

use App\Csv\CsvParser;
use App\Database\ConnectionFactory;
use App\Import\CsvImportStager;
use App\Import\ImportDiffService;
use App\Import\ImportPreviewService;
use App\Import\ImportStagingRepository;
use App\Import\StagedEnrolmentValidator;
use App\Validation\EnrolmentValidator;
use PHPUnit\Framework\TestCase;

final class ImportPreviewServiceTest extends TestCase
{
    private PDO $pdo;
    private ImportStagingRepository $repository;
    private string $csvPath;

    protected function setUp(): void
    {
        $this->pdo = ConnectionFactory::createFromEnvironment();
        $this->repository = new ImportStagingRepository($this->pdo);

        $this->csvPath = sys_get_temp_dir()
            . '/preview-test-' . bin2hex(random_bytes(4)) . '.csv';

        $csv = <<<'CSV'
email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at
john@example.com,john,doe,MATH101,student,2026-01-01T09:00:00,2026-12-31T17:00:00,active,2026-01-01T08:00:00
CSV;

        file_put_contents($this->csvPath, $csv);
    }

    protected function tearDown(): void
    {
        if (isset($this->csvPath) && file_exists($this->csvPath)) {
            unlink($this->csvPath);
        }
    }

    public function testGeneratesPreviewAndMarksBatchAsPreviewed(): void
    {
        $stager = new CsvImportStager(
            new CsvParser(),
            $this->repository
        );

        $validator = new StagedEnrolmentValidator(
            $this->repository,
            new EnrolmentValidator()
        );

        $diffService = new ImportDiffService(
            $this->repository
        );

        $previewService = new ImportPreviewService(
            $stager,
            $validator,
            $diffService,
            $this->repository
        );

        $batchId = $previewService->preview($this->csvPath);

        $statusStatement = $this->pdo->prepare(
            'SELECT status FROM import_batches WHERE id = :batch_id'
        );

        $statusStatement->execute([
            'batch_id' => $batchId,
        ]);

        self::assertSame('previewed', $statusStatement->fetchColumn());

        $results = $this->repository->fetchDiffResults($batchId);

        self::assertCount(1, $results);
        self::assertSame('create', $results[0]['action']);
        self::assertSame('ok', $results[0]['reason']);

        $delete = $this->pdo->prepare(
            'DELETE FROM import_batches WHERE id = :batch_id'
        );

        $delete->execute([
            'batch_id' => $batchId,
        ]);
    }
}
