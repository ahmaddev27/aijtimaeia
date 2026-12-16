<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

const TWO_FACTOR_COLUMNS = ['two_factor_exempt', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'];

function dropTwoFactorMigration(): object
{
    return require database_path('migrations/2026_12_24_100004_drop_two_factor_columns_from_users.php');
}

it('leaves no two-factor column on users after a fresh migrate', function () {
    foreach (TWO_FACTOR_COLUMNS as $column) {
        expect(Schema::hasColumn('users', $column))->toBeFalse();
    }
});

it('restores the four columns with their old types and defaults on down(), and drops them again on up()', function () {
    $migration = dropTwoFactorMigration();

    try {
        $migration->down();
        $columns = collect(Schema::getColumns('users'))->keyBy('name');

        expect(Schema::hasColumns('users', TWO_FACTOR_COLUMNS))->toBeTrue()
            ->and($columns['two_factor_exempt']['nullable'])->toBeFalse()
            ->and(trim((string) $columns['two_factor_exempt']['default'], "'\""))->toBe('0')
            ->and($columns['two_factor_secret']['type_name'])->toBe('text')
            ->and($columns['two_factor_secret']['nullable'])->toBeTrue()
            ->and($columns['two_factor_recovery_codes']['type_name'])->toBe('text')
            ->and($columns['two_factor_confirmed_at']['type_name'])->toBe('timestamp')
            ->and($columns['two_factor_confirmed_at']['nullable'])->toBeTrue();
    } finally {
        if (Schema::hasColumn('users', 'two_factor_secret')) {
            $migration->up();
        }
    }

    expect(Schema::hasColumn('users', 'two_factor_secret'))->toBeFalse();
});
