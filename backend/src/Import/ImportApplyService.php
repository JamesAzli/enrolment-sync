<?php

declare(strict_types=1);

namespace App\Import;

use RuntimeException;
use Throwable;

final class ImportApplyService
{
    public function __construct(
        private readonly ImportStagingRepository $repository
    ) {}

    public function apply(int $batchId): void
    {
        $pdo = $this->repository->getConnection();

        try {
            $pdo->beginTransaction();

            // Lock this batch so another process cannot apply it simultaneously.
            $statement = $pdo->prepare(
                'SELECT status
                 FROM import_batches
                 WHERE id = :batch_id
                 FOR UPDATE'
            );

            $statement->execute([
                'batch_id' => $batchId,
            ]);

            $status = $statement->fetchColumn();

            if ($status === false) {
                throw new RuntimeException(
                    'Import batch not found.'
                );
            }

            if ($status !== 'previewed') {
                throw new RuntimeException(
                    'Only previewed import batches can be applied.'
                );
            }

            $this->repository->applyDiffResults($batchId);

            $this->repository->updateBatchStatus(
                $batchId,
                'applied'
            );

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $exception;
        }
    }
}
