<?php

declare(strict_types=1);

use App\Database\ConnectionFactory;
use App\Import\ImportStagingRepository;
use PHPUnit\Framework\TestCase;

final class FetchDiffResultsTest extends TestCase
{
    private PDO $pdo;
    private ImportStagingRepository $repository;
    private int $batchId;

    protected function setUp(): void
    {
        $this->pdo = ConnectionFactory::createFromEnvironment();
        $this->repository = new ImportStagingRepository($this->pdo);

        $this->batchId = $this->repository->createBatch(
            'fetch-diff-results-test.csv'
        );

        $insert = $this->pdo->prepare(
            <<<'SQL'
            INSERT INTO import_rows (
                batch_id,
                line_number,
                data,
                action,
                reason
            )
            VALUES
                (:batch_id, 1, '{}'::jsonb, 'create', 'ok'),
                (:batch_id, 2, '{}'::jsonb, 'update', 'ok'),
                (:batch_id, 3, '{}'::jsonb, 'skip', 'stale_source')
            SQL
        );

        $insert->execute(['batch_id' => $this->batchId]);
    }

    protected function tearDown(): void
    {
        if (isset($this->batchId)) {
            $delete = $this->pdo->prepare(
                'DELETE FROM import_batches WHERE id = :batch_id'
            );

            $delete->execute(['batch_id' => $this->batchId]);
        }
    }

    public function testFetchesDiffResultsInOrder(): void
    {
        $results = $this->repository->fetchDiffResults(
            $this->batchId
        );

        self::assertCount(3, $results);
        self::assertSame('create', $results[0]['action']);
        self::assertSame('update', $results[1]['action']);
        self::assertSame('skip', $results[2]['action']);
        self::assertSame('stale_source', $results[2]['reason']);
    }

    public function testSupportsPagination(): void
    {
        $firstPage = $this->repository->fetchDiffResults(
            $this->batchId,
            0,
            2
        );

        self::assertCount(2, $firstPage);

        $lastId = (int) $firstPage[1]['id'];

        $secondPage = $this->repository->fetchDiffResults(
            $this->batchId,
            $lastId,
            2
        );

        self::assertCount(1, $secondPage);
        self::assertSame('skip', $secondPage[0]['action']);
    }
}
