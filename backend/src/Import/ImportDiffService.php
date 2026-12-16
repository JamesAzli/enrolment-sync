<?php

declare(strict_types=1);

namespace App\Import;

final class ImportDiffService
{
    public function __construct(
        private readonly ImportStagingRepository $repository
    ) {}

    public function generate(int $batchId): void
    {
        $this->repository->markRoleConflicts($batchId);
        $this->repository->markInFileDuplicates($batchId);
        $this->repository->compareRowsWithEnrolments($batchId);
    }
}
