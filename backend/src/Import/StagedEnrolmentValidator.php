<?php

declare(strict_types=1);

namespace App\Import;

use App\Validation\EnrolmentValidator;

final class StagedEnrolmentValidator
{
    private const BATCH_SIZE = 500;

    public function __construct(
        private readonly ImportStagingRepository $repository,
        private readonly EnrolmentValidator $validator
    ) {
    }

    public function validate(int $batchId): void
    {
        $afterId = 0;

        while (true) {
            $rows = $this->repository->fetchRowsForValidation(
                $batchId,
                $afterId,
                self::BATCH_SIZE
            );

            if ($rows === []) {
                break;
            }

            foreach ($rows as $row) {
                $afterId = $row['id'];

                // Handle malformed CSV rows before normal validation.
                if (isset($row['data']['_parse_error'])) {
                    $this->repository->updateValidatedRow(
                        $row['id'],
                        $row['data'],
                        'skip',
                        'missing_field'
                    );

                    continue;
                }

                $result = $this->validator->validate($row['data']);

                // Invalid records must not participate in later checks.
                if (!$result['valid']) {
                    $this->repository->updateValidatedRow(
                        $row['id'],
                        $result['data'],
                        'skip',
                        $result['reason']
                    );

                    continue;
                }

                $data = $result['data'];

                // Convert DateTimeImmutable values into JSON-compatible strings.
                foreach ([
                    'starts_at',
                    'ends_at',
                    'source_updated_at',
                ] as $field) {
                    $data[$field] = $data[$field]->format(
                        'Y-m-d\TH:i:sP'
                    );
                }

                // Valid rows remain unclassified until the diff stage.
                $this->repository->updateValidatedRow(
                    $row['id'],
                    $data,
                    null,
                    null
                );
            }
        }
    }
}
