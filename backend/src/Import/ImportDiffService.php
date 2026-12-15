<?php

declare(strict_types=1);

namespace App\Import;

final class ImportDiffService
{
    public function __construct(
        private readonly ImportStagingRepository $repository
    ) {
    }

    public function generate(int $batchId): void
    {
        // Step 1: Identify role conflicts.
        $this->repository->markRoleConflicts($batchId);

        // Step 2: Identify duplicates and stale rows.
        $this->repository->markInFileDuplicates($batchId);

        // Step 3: Compare remaining rows against existing enrolments.
        $this->repository->compareRowsWithEnrolments($batchId);
    }
}
