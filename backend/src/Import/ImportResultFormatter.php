<?php

declare(strict_types=1);

namespace App\Import;

use InvalidArgumentException;
use JsonException;

final class ImportResultFormatter
{
    /**
     * @throws JsonException
     */
    public function formatJsonRow(array $row): string
    {
        return json_encode([
            'line' => (int) $row['line_number'] - 1,
            'action' => $row['action'],
            'reason' => $row['reason'],
        ], JSON_THROW_ON_ERROR);
    }

    public function formatTextRow(array $row): string
    {
        return sprintf(
            'Line %d: %s (%s)',
            (int) $row['line_number'] - 1,
            $row['action'],
            $row['reason']
        );
    }

    public function validateFormat(string $format): void
    {
        if (!in_array($format, ['json', 'text'], true)) {
            throw new InvalidArgumentException(
                'Format must be either json or text.'
            );
        }
    }
}
