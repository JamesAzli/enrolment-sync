<?php

declare(strict_types=1);

namespace App\Validation;

use DateTimeImmutable;
use DateTimeZone;

final class EnrolmentValidator
{
    private const TIMEZONE = 'Pacific/Auckland';

    private const VALID_ROLES = [
        'student',
        'teacher',
        'assistant',
    ];

    private const VALID_STATUSES = [
        'active',
        'suspended',
    ];

    /**
     * Validate and normalize one enrolment record.
     *
     * @param array<string, ?string> $data
     * @return array{
     *     valid: bool,
     *     reason: string,
     *     data: array<string, mixed>
     * }
     */
    public function validate(array $data): array
    {
        $requiredFields = [
            'email',
            'first_name',
            'last_name',
            'course_code',
            'role',
            'starts_at',
            'ends_at',
            'status',
            'source_updated_at',
        ];

        foreach ($requiredFields as $field) {
            if (!isset($data[$field]) || trim($data[$field]) === '') {
                return $this->invalid('missing_field', $data);
            }
        }

        $data['email'] = strtolower(trim($data['email']));

        if (filter_var($data['email'], FILTER_VALIDATE_EMAIL) === false) {
            return $this->invalid('invalid_email', $data);
        }

        $data['first_name'] = $this->normalizeName($data['first_name']);
        $data['last_name'] = $this->normalizeName($data['last_name']);

        $data['course_code'] = strtoupper(trim($data['course_code']));
        $data['role'] = strtolower(trim($data['role']));
        $data['status'] = strtolower(trim($data['status']));

        if (!in_array($data['role'], self::VALID_ROLES, true)) {
            return $this->invalid('missing_field', $data);
        }

        if (!in_array($data['status'], self::VALID_STATUSES, true)) {
            return $this->invalid('missing_field', $data);
        }

        $timezone = new DateTimeZone(self::TIMEZONE);

        $startsAt = $this->parseLocalDate($data['starts_at'], $timezone);
        $endsAt = $this->parseLocalDate($data['ends_at'], $timezone);
        $sourceUpdatedAt = $this->parseLocalDate(
            $data['source_updated_at'],
            $timezone
        );

        if ($startsAt === null || $endsAt === null || $sourceUpdatedAt === null) {
            return $this->invalid('bad_date', $data);
        }

        if ($endsAt < $startsAt) {
            return $this->invalid('ends_before_start', $data);
        }

        $utc = new DateTimeZone('UTC');

        $data['starts_at'] = $startsAt->setTimezone($utc);
        $data['ends_at'] = $endsAt->setTimezone($utc);
        $data['source_updated_at'] = $sourceUpdatedAt->setTimezone($utc);

        return [
            'valid' => true,
            'reason' => 'ok',
            'data' => $data,
        ];
    }

    private function normalizeName(string $name): string
    {
        $name = trim($name);
        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;

        return mb_convert_case($name, MB_CASE_TITLE, 'UTF-8');
    }

    private function parseLocalDate(
        string $value,
        DateTimeZone $timezone
    ): ?DateTimeImmutable {
        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d\TH:i:s',
            trim($value),
            $timezone
        );

        $errors = DateTimeImmutable::getLastErrors();

        if (
            $date === false
            || ($errors !== false && (
                $errors['warning_count'] > 0
                || $errors['error_count'] > 0
            ))
            || $date->format('Y-m-d\TH:i:s') !== trim($value)
        ) {
            return null;
        }

        return $date;
    }

    /**
     * @param array<string, ?string> $data
     * @return array{valid: false, reason: string, data: array<string, mixed>}
     */
    private function invalid(string $reason, array $data): array
    {
        return [
            'valid' => false,
            'reason' => $reason,
            'data' => $data,
        ];
    }
}
