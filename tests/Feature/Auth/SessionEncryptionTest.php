<?php

use Illuminate\Http\Request;
use Illuminate\Session\EncryptedStore;
use Illuminate\Support\Facades\Route;

it('encrypts sessions unless the environment says otherwise', function () {
    $config = file_get_contents(config_path('session.php'));

    expect($config)->toContain("env('SESSION_ENCRYPT', true)")
        ->and(config('session.encrypt'))->toBeTrue()
        ->and(app('session')->driver())->toBeInstanceOf(EncryptedStore::class);
});

it('stores the session payload encrypted', function () {
    $store = app('session')->driver();
    $store->put('generated_password', 'plain-marker-value');
    $store->save();

    $raw = $store->getHandler()->read($store->getId());

    expect($raw)->not->toBe('')
        ->and($raw)->not->toContain('plain-marker-value')
        ->and(decrypt($raw, false))->toContain('plain-marker-value');
});

it('does not flash person identifiers back after a failed validation', function () {
    Route::middleware('web')->post('/_flash-probe', fn (Request $request) => $request->validate(['required_field' => 'required']));

    $this->from('/_flash-probe')->post('/_flash-probe', [
        'national_id' => '000000000', // @fake-pii
        'full_name' => 'اسم تجريبي',
        'phone_primary' => '0000000000', // @fake-pii
        'person' => ['national_id' => '000000000', 'phone' => '0000000000', 'city' => 'kept-city'], // @fake-pii
        'note' => 'kept',
    ])->assertSessionHasErrors('required_field');

    $old = session()->getOldInput();
    expect($old)->toHaveKey('note')
        ->not->toHaveKeys(['national_id', 'full_name', 'phone_primary'])
        ->and($old['person'])->toBe(['city' => 'kept-city']);
});
