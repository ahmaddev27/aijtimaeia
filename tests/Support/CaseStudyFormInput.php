<?php

namespace Tests\Support;

use App\Models\User;
use Spatie\Permission\Models\Permission;

/** Builders for the create-form tests: a user with chosen permissions and a valid request body. */
final class CaseStudyFormInput
{
    /** @param  list<string>  $permissions */
    public static function user(array $permissions): User
    {
        $user = User::factory()->create();

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
            $user->givePermissionTo($permission);
        }

        return $user;
    }

    /**
     * @param  array<string, mixed>  $person  fields of the `person` block that replace the defaults
     * @param  array<string, mixed>  $study  fields of the study that replace the defaults
     * @return array<string, mixed>
     */
    public static function body(?int $personId, array $person = [], array $study = []): array
    {
        return [
            'person_id' => $personId,
            'person' => [
                'full_name' => 'اسم تجريبي للدراسة',
                'gender' => 'male',
                'marital_status' => 'married',
                ...$person,
            ],
            'task_title' => 'مهمة تجريبية',
            'sender_type' => 'other',
            'sender_name' => 'جهة تجريبية',
            'family_size' => 5,
            'housing_type' => 'owned',
            'housing_condition' => 'حالة جيدة',
            'case_description' => 'وصف الحالة للاختبار',
            ...$study,
        ];
    }
}
