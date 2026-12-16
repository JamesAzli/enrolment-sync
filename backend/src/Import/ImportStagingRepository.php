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

        $payload = [];

        foreach ($rows as $row) {
            $payload[] = [
                'line_number' => $row['line'],
                'data' => $row['data'],
            ];
        }

        $json = json_encode($payload, JSON_THROW_ON_ERROR);

        $statement = $this->pdo->prepare(
            'INSERT INTO import_rows (batch_id, line_number, data)
         SELECT
             :batch_id,
             (item->>\'line_number\')::BIGINT,
             item->\'data\'
         FROM jsonb_array_elements(CAST(:rows AS JSONB)) AS item'
        );

        $statement->execute([
            'batch_id' => $batchId,
            'rows' => $json,
        ]);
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

    public function markRoleConflicts(int $batchId): void
    {
        $statement = $this->pdo->prepare(
            'WITH conflicting_groups AS (
            SELECT
                data->>\'email\' AS email,
                data->>\'course_code\' AS course_code
            FROM import_rows
            WHERE batch_id = :batch_id_select
              AND action IS NULL
            GROUP BY
                data->>\'email\',
                data->>\'course_code\'
            HAVING MIN(data->>\'role\') <> MAX(data->>\'role\')
        )
        UPDATE import_rows AS rows
        SET action = \'conflict\',
            reason = \'role_conflict_in_file\'
        FROM conflicting_groups AS groups
        WHERE rows.batch_id = :batch_id_update
          AND rows.action IS NULL
          AND rows.data->>\'email\' = groups.email
          AND rows.data->>\'course_code\' = groups.course_code'
        );

        $statement->execute([
            'batch_id_select' => $batchId,
            'batch_id_update' => $batchId,
        ]);
    }

    public function markInFileDuplicates(int $batchId): void
    {
        $statement = $this->pdo->prepare(
            'WITH ranked_rows AS (
            SELECT
                id,
                data->>\'email\' AS email,
                data->>\'course_code\' AS course_code,
                data->>\'role\' AS role,
                (data->>\'source_updated_at\')::timestamptz AS source_updated_at,
                FIRST_VALUE(
                    (data->>\'source_updated_at\')::timestamptz
                ) OVER (
                    PARTITION BY
                        data->>\'email\',
                        data->>\'course_code\',
                        data->>\'role\'
                    ORDER BY line_number ASC
                ) AS first_source_updated_at,
                ROW_NUMBER() OVER (
                    PARTITION BY
                        data->>\'email\',
                        data->>\'course_code\',
                        data->>\'role\'
                    ORDER BY line_number ASC
                ) AS row_number
            FROM import_rows
            WHERE batch_id = :batch_id
              AND action IS NULL
        )
        UPDATE import_rows AS target
        SET action = \'skip\',
            reason = CASE
                WHEN ranked.source_updated_at < ranked.first_source_updated_at
                    THEN \'stale_source\'
                ELSE \'duplicate_in_file\'
            END
        FROM ranked_rows AS ranked
        WHERE target.id = ranked.id
          AND ranked.row_number > 1'
        );

        $statement->execute([
            'batch_id' => $batchId,
        ]);
    }

    public function compareRowsWithEnrolments(int $batchId): void
    {
        $statement = $this->pdo->prepare(
            'WITH comparisons AS (
            SELECT
                staged.id,
                CASE
                    WHEN existing.id IS NULL
                        THEN \'create\'
                    WHEN (staged.data->>\'source_updated_at\')::timestamptz
                         < existing.source_updated_at
                        THEN \'skip\'
                    WHEN (staged.data->>\'source_updated_at\')::timestamptz
                         = existing.source_updated_at
                         AND staged.data->>\'first_name\' = existing.first_name
                         AND staged.data->>\'last_name\' = existing.last_name
                         AND staged.data->>\'role\' = existing.role
                         AND staged.data->>\'status\' = existing.status
                         AND (staged.data->>\'starts_at\')::timestamptz = existing.starts_at
                         AND (staged.data->>\'ends_at\')::timestamptz = existing.ends_at
                        THEN \'unchanged\'
                    ELSE \'update\'
                END AS action,
                CASE
                    WHEN existing.id IS NOT NULL
                         AND (staged.data->>\'source_updated_at\')::timestamptz
                             < existing.source_updated_at
                        THEN \'stale_source\'
                    ELSE \'ok\'
                END AS reason
            FROM import_rows AS staged
            LEFT JOIN enrolments AS existing
                ON existing.email = staged.data->>\'email\'
                AND existing.course_code = staged.data->>\'course_code\'
            WHERE staged.batch_id = :batch_id
              AND staged.action IS NULL
        )
        UPDATE import_rows AS target
        SET action = comparisons.action,
            reason = comparisons.reason
        FROM comparisons
        WHERE target.id = comparisons.id'
        );

        $statement->execute([
            'batch_id' => $batchId,
        ]);
    }

    public function fetchDiffResults(
        int $batchId,
        int $afterId = 0,
        int $limit = 500,
        ?string $action = null
    ): array {
        if ($limit < 1) {
            throw new \InvalidArgumentException(
                'Limit must be greater than zero.'
            );
        }

        $sql = <<<'SQL'
        SELECT
            id,
            line_number,
            data,
            action,
            reason
        FROM import_rows
        WHERE batch_id = :batch_id
          AND id > :after_id
          AND action IS NOT NULL
    SQL;

        if ($action !== null) {
            $sql .= ' AND action = :action';
        }

        $sql .= ' ORDER BY id ASC LIMIT :limit';

        $statement = $this->pdo->prepare($sql);

        $statement->bindValue(':batch_id', $batchId, PDO::PARAM_INT);
        $statement->bindValue(':after_id', $afterId, PDO::PARAM_INT);
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);

        if ($action !== null) {
            $statement->bindValue(':action', $action, PDO::PARAM_STR);
        }

        $statement->execute();

        return $statement->fetchAll();
    }

    public function fetchRejectedRows(int $batchId): array
    {
        $statement = $this->pdo->prepare(
            <<<'SQL'
        SELECT
            line_number,
            data,
            action,
            reason
        FROM import_rows
        WHERE batch_id = :batch_id
          AND action IN ('skip', 'conflict')
        ORDER BY line_number ASC
        SQL
        );

        $statement->execute([
            'batch_id' => $batchId,
        ]);

        return $statement->fetchAll();
    }

    public function applyDiffResults(int $batchId): void
    {
        $statement = $this->pdo->prepare(
            <<<'SQL'
        INSERT INTO enrolments (
            email,
            first_name,
            last_name,
            course_code,
            role,
            starts_at,
            ends_at,
            status,
            source_updated_at,
            updated_at
        )
        SELECT
            data->>'email',
            data->>'first_name',
            data->>'last_name',
            data->>'course_code',
            data->>'role',
            (data->>'starts_at')::timestamptz,
            (data->>'ends_at')::timestamptz,
            data->>'status',
            (data->>'source_updated_at')::timestamptz,
            CURRENT_TIMESTAMP
        FROM import_rows
        WHERE batch_id = :batch_id
          AND action IN ('create', 'update')
        ORDER BY id ASC
        ON CONFLICT (email, course_code)
        DO UPDATE SET
            first_name = EXCLUDED.first_name,
            last_name = EXCLUDED.last_name,
            role = EXCLUDED.role,
            starts_at = EXCLUDED.starts_at,
            ends_at = EXCLUDED.ends_at,
            status = EXCLUDED.status,
            source_updated_at = EXCLUDED.source_updated_at,
            updated_at = CURRENT_TIMESTAMP
        WHERE EXCLUDED.source_updated_at >= enrolments.source_updated_at
        SQL
        );

        $statement->execute([
            'batch_id' => $batchId,
        ]);
    }
    public function getConnection(): PDO
    {
        return $this->pdo;
    }

    public function findBatch(int $batchId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, filename, status, created_at, completed_at
         FROM import_batches
         WHERE id = :batch_id'
        );

        $statement->execute([
            'batch_id' => $batchId,
        ]);

        $batch = $statement->fetch();

        return $batch === false ? null : $batch;
    }

    public function updateBatchStatus(int $batchId, string $status): void
    {
        $allowedStatuses = [
            'processing',
            'previewed',
            'applied',
            'failed',
        ];

        if (!in_array($status, $allowedStatuses, true)) {
            throw new \InvalidArgumentException(
                'Invalid import batch status.'
            );
        }

        $statement = $this->pdo->prepare(
            <<<'SQL'
        UPDATE import_batches
        SET status = :status,
            completed_at = CASE
                WHEN :status_completed IN ('applied', 'failed')
                    THEN CURRENT_TIMESTAMP
                ELSE completed_at
            END
        WHERE id = :batch_id
        SQL
        );

        $statement->execute([
            'status' => $status,
            'status_completed' => $status,
            'batch_id' => $batchId,
        ]);
    }

    public function updateValidatedRows(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $payload = [];

        foreach ($rows as $row) {
            $payload[] = [
                'id' => $row['id'],
                'data' => $row['data'],
                'action' => $row['action'],
                'reason' => $row['reason'],
            ];
        }

        $json = json_encode($payload, JSON_THROW_ON_ERROR);

        $statement = $this->pdo->prepare(
            'UPDATE import_rows AS target
         SET
             data = source.data,
             action = source.action,
             reason = source.reason
         FROM jsonb_to_recordset(CAST(:rows AS JSONB))
         AS source(
             id BIGINT,
             data JSONB,
             action VARCHAR(20),
             reason VARCHAR(50)
         )
         WHERE target.id = source.id'
        );

        $statement->execute(['rows' => $json]);
    }
}
