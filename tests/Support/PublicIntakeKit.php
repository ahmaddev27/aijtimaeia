<?php

namespace Tests\Support;

use App\Models\Governorate;
use App\Models\IntakeTicket;
use App\Models\Person;

/** One governorate with its intake switch, a ticket of a known number and a person of a known national id (all fake). */
final class PublicIntakeKit
{
    public const HOST = 'http://intake.test';

    public const MAIN_HOST = 'http://localhost';

    public const CODE = '48291300';

    public const FAILED = 'تعذّر التحقق من البيانات';

    public const CLOSED = 'استقبال الطلبات متوقف حالياً، يرجى المحاولة لاحقاً';

    /** @return array{governorate: Governorate, person: Person, ticket: IntakeTicket} */
    public static function make(bool $open = true): array
    {
        IntakeTestKit::useKey();
        $governorate = Governorate::factory()->create(['intake_open' => $open]);
        $person = Person::factory()->create(['governorate_id' => $governorate->id]);

        return ['governorate' => $governorate, 'person' => $person, 'ticket' => IntakeTestKit::ticket($governorate, [], self::CODE)];
    }

    public static function url(string $path = ''): string
    {
        $path = ltrim($path, '/');

        return $path === '' ? self::HOST : self::HOST.'/'.$path;
    }

    /** @return array<string, mixed> a valid form body */
    public static function form(array $override = []): array
    {
        return [
            'full_name' => 'اسم تجريبي للطلب', 'gender' => 'male', 'marital_status' => 'married',
            'task_title' => 'مهمة تجريبية', 'family_size' => 5, 'housing_type' => 'owned',
            'housing_condition' => 'حالة جيدة', 'case_description' => 'وصف الحالة للاختبار',
            ...$override,
        ];
    }

    /** @return array<string, mixed> the session the check leaves behind */
    public static function verified(IntakeTicket $ticket, Person $person): array
    {
        return ['intake.verified' => ['ticket_id' => $ticket->id, 'person_id' => $person->id, 'expires_at' => now()->addMinutes(10)->getTimestamp()]];
    }
}
