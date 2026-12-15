<?php

declare(strict_types=1);

namespace App\Import;

final class ImportPreviewService
{
    public function __construct(
        private readonly CsvImportStager $stager,
        private readonly StagedEnrolmentValidator $validator,
        private readonly ImportDiffService $diffService,
        private readonly ImportStagingRepository $repository
    ) {}

    public function preview(string $filePath): int
    {
        $batchId = null;

        try {
            // 1. Parse the CSV and stage its records.
            $batchId = $this->stager->stage($filePath);

            // 2. Validate and normalize staged records.
            $this->validator->validate($batchId);

            // 3. Generate the diff.
            $this->diffService->generate($batchId);

            // 4. Mark the batch ready for application.
            $this->repository->updateBatchStatus(
                $batchId,
                'previewed'
            );

            return $batchId;
        } catch (\Throwable $exception) {
            if ($batchId !== null) {
                $this->repository->updateBatchStatus(
                    $batchId,
                    'failed'
                );
            }

            throw $exception;
        }
    }
}
