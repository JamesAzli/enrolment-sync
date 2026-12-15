<?php

declare(strict_types=1);

namespace App\Import;

use App\Csv\CsvParser;

final class CsvImportStager
{
    private const BATCH_SIZE = 500;

    public function __construct(
        private readonly CsvParser $parser,
        private readonly ImportStagingRepository $repository
    ) {
    }

    public function stage(string $filePath): int
    {
        $filename = basename($filePath);

        $batchId = $this->repository->createBatch($filename);

        $buffer = [];

        foreach ($this->parser->parse($filePath) as $record) {
            $data = $record['data'];

            // Preserve parsing errors for the validation stage.
            if (isset($record['error'])) {
                $data['_parse_error'] = $record['error'];
            }

            $buffer[] = [
                'line' => $record['line'],
                'data' => $data,
            ];

            if (count($buffer) >= self::BATCH_SIZE) {
                $this->repository->insertRows($batchId, $buffer);
                $buffer = [];
            }
        }

        // Insert any remaining rows.
        if ($buffer !== []) {
            $this->repository->insertRows($batchId, $buffer);
        }

        return $batchId;
    }
}
