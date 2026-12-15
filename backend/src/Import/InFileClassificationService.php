<?php

declare(strict_types=1);

namespace App\Import;

final class InFileClassificationService
{
    public function __construct(
        private readonly ImportStagingRepository $repository
    ) {
    }

    public function classify(int $batchId): void
    {
        // Identify records with conflicting roles first.
        $this->repository->markRoleConflicts($batchId);

        // Identify duplicates among the remaining valid records.
        $this->repository->markInFileDuplicates($batchId);
    }
}
