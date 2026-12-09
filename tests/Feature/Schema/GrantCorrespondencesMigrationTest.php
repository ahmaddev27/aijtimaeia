<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('gives the correspondence permissions to the roles that print case-study letters, and to no other', function () {
    // Two printing roles: Laravel flags a lazy load only on a model that was fetched together with others.
    $printer = Role::findOrCreate('printer_role', 'web')->givePermissionTo(Permission::findOrCreate('case_studies.print', 'web'));
    $secondPrinter = Role::findOrCreate('second_printer_role', 'web')->givePermissionTo('case_studies.print');
    $other = Role::findOrCreate('other_role', 'web')->givePermissionTo(Permission::findOrCreate('reports.view', 'web'));

    (require database_path('migrations/2026_12_11_300003_grant_correspondences_to_print_roles.php'))->up();

    expect($printer->fresh()->hasPermissionTo('correspondences.view'))->toBeTrue()
        ->and($printer->fresh()->hasPermissionTo('correspondences.create'))->toBeTrue()
        ->and($secondPrinter->fresh()->hasPermissionTo('correspondences.create'))->toBeTrue()
        ->and($other->fresh()->permissions->pluck('name')->all())->toBe(['reports.view']);
});

it('can run twice without failing', function () {
    Role::findOrCreate('printer_role', 'web')->givePermissionTo(Permission::findOrCreate('case_studies.print', 'web'));
    $migration = require database_path('migrations/2026_12_11_300003_grant_correspondences_to_print_roles.php');

    $migration->up();
    $migration->up();

    expect(Permission::query()->where('name', 'correspondences.view')->count())->toBe(1);
});
