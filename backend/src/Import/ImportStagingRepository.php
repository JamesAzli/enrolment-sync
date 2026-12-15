<?php

declare(strict_types=1);

namespace App\Import;

use PDO;
use RuntimeException;

final class ImportStagingRepository
{
    public function __construct(
        private readonly PDO $pdo
    ) {
    }

    public function createBatch(string $filename): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO import_batches (filename)
             VALUES (:filename)
             RETURNING id'
        );

        $statement->execute([
            'filename' => $filename,
        ]);

        $batchId = $statement->fetchColumn();

        if ($batchId === false) {
            throw new RuntimeException(
                'Unable to create import batch.'
            );
        }

        return (int) $batchId;
    }

    /**
     * @param array<int, array{line: int, data: array<string, mixed>}> $rows
     */
    public function insertRows(int $batchId, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO import_rows (batch_id, line_number, data)
             VALUES (:batch_id, :line_number, CAST(:data AS JSONB))'
        );

        foreach ($rows as $row) {
            $json = json_encode(
                $row['data'],
                JSON_THROW_ON_ERROR
            );

            $statement->execute([
                'batch_id' => $batchId,
                'line_number' => $row['line'],
                'data' => $json,
            ]);
        }
    }
}
