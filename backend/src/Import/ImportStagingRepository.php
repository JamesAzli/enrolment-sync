<?php

declare(strict_types=1);

namespace App\Import;

use PDO;
use RuntimeException;

final class ImportStagingRepository
{
    public function __construct(
        private readonly PDO $pdo
    ) {}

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


    /**
     * @return array<int, array{
     *     id: int,
     *     line_number: int,
     *     data: array<string, mixed>
     * }>
     */
    public function fetchRowsForValidation(
        int $batchId,
        int $afterId,
        int $limit = 500
    ): array {
        if ($limit < 1) {
            throw new \InvalidArgumentException(
                'Limit must be greater than zero.'
            );
        }
        $statement = $this->pdo->prepare(
            'SELECT id, line_number, data
         FROM import_rows
         WHERE batch_id = :batch_id
           AND id > :after_id
         ORDER BY id ASC
         LIMIT :limit'
        );

        $statement->bindValue(':batch_id', $batchId, PDO::PARAM_INT);
        $statement->bindValue(':after_id', $afterId, PDO::PARAM_INT);
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);

        $statement->execute();

        $rows = [];

        while ($row = $statement->fetch()) {
            $rows[] = [
                'id' => (int) $row['id'],
                'line_number' => (int) $row['line_number'],
                'data' => json_decode(
                    $row['data'],
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                ),
            ];
        }

        return $rows;
    }

    public function updateRowResult(
        int $rowId,
        string $action,
        string $reason
    ): void {
        $statement = $this->pdo->prepare(
            'UPDATE import_rows
         SET action = :action,
             reason = :reason
         WHERE id = :id'
        );

        $statement->execute([
            'id' => $rowId,
            'action' => $action,
            'reason' => $reason,
        ]);
    }

    public function updateValidatedRow(
        int $rowId,
        array $data,
        ?string $action,
        ?string $reason
    ): void {
        $statement = $this->pdo->prepare(
            'UPDATE import_rows
         SET data = CAST(:data AS JSONB),
             action = :action,
             reason = :reason
         WHERE id = :id'
        );

        $statement->execute([
            'id' => $rowId,
            'data' => json_encode($data, JSON_THROW_ON_ERROR),
            'action' => $action,
            'reason' => $reason,
        ]);
    }
}
