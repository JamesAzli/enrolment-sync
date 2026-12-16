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
            $batchId = $this->stager->stage($filePath);
            $this->validator->validate($batchId);
            $this->diffService->generate($batchId);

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
