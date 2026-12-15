<?php

declare(strict_types=1);

use App\Validation\EnrolmentValidator;
use PHPUnit\Framework\TestCase;

final class EnrolmentValidatorTest extends TestCase
{
    private function validEnrolment(): array
    {
        return [
            'email' => '  JOHN@EXAMPLE.COM ',
            'first_name' => '  jOhN  ',
            'last_name' => '  dOE  ',
            'course_code' => ' math101 ',
            'role' => 'student',
            'starts_at' => '2026-01-01T09:00:00',
            'ends_at' => '2026-06-01T17:00:00',
            'status' => 'active',
            'source_updated_at' => '2026-01-01T08:00:00',
        ];
    }

    public function testItValidatesAndNormalizesAnEnrolment(): void
    {
        $validator = new EnrolmentValidator();

        $result = $validator->validate($this->validEnrolment());

        self::assertTrue($result['valid']);
        self::assertSame('ok', $result['reason']);

        self::assertSame(
            'john@example.com',
            $result['data']['email']
        );

        self::assertSame('John', $result['data']['first_name']);
        self::assertSame('Doe', $result['data']['last_name']);
        self::assertSame('MATH101', $result['data']['course_code']);
    }

    public function testItRejectsAnInvalidEmail(): void
    {
        $data = $this->validEnrolment();
        $data['email'] = 'not-an-email';

        $validator = new EnrolmentValidator();

        $result = $validator->validate($data);

        self::assertFalse($result['valid']);
        self::assertSame('invalid_email', $result['reason']);
    }

    public function testItRejectsMissingRequiredFields(): void
    {
        $data = $this->validEnrolment();
        $data['first_name'] = '';

        $validator = new EnrolmentValidator();

        $result = $validator->validate($data);

        self::assertFalse($result['valid']);
        self::assertSame('missing_field', $result['reason']);
    }

    public function testItRejectsInvalidDates(): void
    {
        $data = $this->validEnrolment();
        $data['starts_at'] = 'not-a-date';

        $validator = new EnrolmentValidator();

        $result = $validator->validate($data);

        self::assertFalse($result['valid']);
        self::assertSame('bad_date', $result['reason']);
    }

    public function testItRejectsAnEndDateBeforeTheStartDate(): void
    {
        $data = $this->validEnrolment();
        $data['starts_at'] = '2026-06-01T17:00:00';
        $data['ends_at'] = '2026-01-01T09:00:00';

        $validator = new EnrolmentValidator();

        $result = $validator->validate($data);

        self::assertFalse($result['valid']);
        self::assertSame('ends_before_start', $result['reason']);
    }

    public function testItConvertsLocalTimestampsToUtc(): void
    {
        $validator = new EnrolmentValidator();

        $result = $validator->validate($this->validEnrolment());

        self::assertTrue($result['valid']);

        self::assertSame(
            '2025-12-31T20:00:00+00:00',
            $result['data']['starts_at']->format('Y-m-d\TH:i:sP')
        );
    }
}
