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
    ) {}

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

            $updates = [];

            foreach ($rows as $row) {
                $afterId = (int) $row['id'];

                if (isset($row['data']['_parse_error'])) {
                    $updates[] = [
                        'id' => $row['id'],
                        'data' => $row['data'],
                        'action' => 'skip',
                        'reason' => 'missing_field',
                    ];

                    continue;
                }

                $result = $this->validator->validate($row['data']);

                if (!$result['valid']) {
                    $updates[] = [
                        'id' => $row['id'],
                        'data' => $result['data'],
                        'action' => 'skip',
                        'reason' => $result['reason'],
                    ];

                    continue;
                }

                $data = $result['data'];

                foreach (
                    [
                        'starts_at',
                        'ends_at',
                        'source_updated_at',
                    ] as $field
                ) {
                    $data[$field] = $data[$field]->format(
                        'Y-m-d\TH:i:sP'
                    );
                }

                $updates[] = [
                    'id' => $row['id'],
                    'data' => $data,
                    'action' => null,
                    'reason' => null,
                ];
            }

            $this->repository->updateValidatedRows($updates);
        }
    }
}
