<?php

declare(strict_types=1);

namespace App\Import;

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

            $this->repository->applyDiffResults($batchId);

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $exception;
        }
    }
}
