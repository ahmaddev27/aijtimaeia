<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('masks bound values in a failed query message on every configured connection', function () {
    foreach (array_keys(config('database.connections')) as $name) {
        expect(config("database.connections.$name.mask_bindings_in_exception_messages"))->toBeTrue("connection $name");
    }
});

it('keeps the bound value out of the message of a failing query', function () {
    $secret = 'bound-value-that-must-not-leak';

    try {
        DB::select('select * from users where a_column_that_does_not_exist = ?', [$secret]);
        $this->fail('The query was expected to fail.');
    } catch (QueryException $e) {
        expect($e->getMessage())->not->toContain($secret)->and($e->getMessage())->toContain('a_column_that_does_not_exist');
    }
});
