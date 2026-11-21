<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

const USERNAME_EXPLAIN_PREFIX = 'explain_user_';

// An empty table makes MySQL answer "no matching row" without any key, so the
// test needs enough rows for the optimizer to choose the index.
beforeEach(function () {
    $template = User::factory()->make()->getAttributes();
    $rows = array_map(
        fn (int $i) => array_merge($template, [
            'username' => USERNAME_EXPLAIN_PREFIX.$i,
            'email' => USERNAME_EXPLAIN_PREFIX.$i.'@example.test',
        ]),
        range(1, 1500),
    );
    foreach (array_chunk($rows, 500) as $chunk) {
        DB::table('users')->insert($chunk);
    }
    DB::statement('ANALYZE TABLE users');
});

afterEach(function () {
    DB::table('users')->where('username', 'like', USERNAME_EXPLAIN_PREFIX.'%')->delete();
});

it('looks a user up by username through the unique index', function () {
    $query = 'select id from users where username = ?';
    $bindings = [USERNAME_EXPLAIN_PREFIX.'700'];

    $this->assertUsesIndex($query, 'uq_users_username', $bindings);
    $this->assertNoFullScan($query, $bindings);
});
