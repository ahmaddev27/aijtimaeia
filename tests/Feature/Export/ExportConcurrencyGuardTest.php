<?php

use App\Exceptions\ExportLimitReached;
use App\Services\Export\ExportConcurrencyGuard;
use Illuminate\Support\Facades\Cache;

beforeEach(fn () => $this->guard = new ExportConcurrencyGuard);

it('runs the export and returns its result', function () {
    expect($this->guard->run(1, fn () => 'done'))->toBe('done');
});

it('refuses a second export by the same user while the first runs', function () {
    $this->guard->run(1, function () {
        expect(fn () => $this->guard->run(1, fn () => null))
            ->toThrow(ExportLimitReached::class, 'لديك تصدير قيد التنفيذ');
    });
});

it('lets other users export while one user is busy', function () {
    $this->guard->run(1, fn () => expect($this->guard->run(2, fn () => 'ok'))->toBe('ok'));
});

it('refuses the fourth export of the system with a try-later message', function () {
    $nest = function (int $user) use (&$nest): string {
        return $user > 4
            ? 'unreached'
            : $this->guard->run($user, fn () => $nest($user + 1));
    };

    expect(fn () => $nest(1))->toThrow(ExportLimitReached::class, 'حاول بعد قليل');
});

it('frees the user lock when the fourth export is refused', function () {
    $this->guard->run(1, fn () => $this->guard->run(2, fn () => $this->guard->run(3, function () {
        expect(fn () => $this->guard->run(4, fn () => null))->toThrow(ExportLimitReached::class);
        expect(Cache::lock('lock:export:user:4', 5)->get())->toBeTrue();
    })));
});

it('releases the lock and the slot after an exception', function () {
    expect(fn () => $this->guard->run(1, fn () => throw new RuntimeException('writer failed')))
        ->toThrow(RuntimeException::class);

    expect($this->guard->run(1, fn () => 'again'))->toBe('again');
    expect(Cache::lock('lock:export:slot:0', 5)->get())->toBeTrue();
});

it('keeps a safety ttl on every lock so a crashed request frees its slot', function () {
    $this->guard->run(1, function () {
        $this->travel(ExportConcurrencyGuard::TTL_SECONDS + 1)->seconds();

        expect($this->guard->run(1, fn () => 'free again'))->toBe('free again');
    });
});

it('exposes the reason of a refusal', function () {
    $this->guard->run(1, function () {
        try {
            $this->guard->run(1, fn () => null);
        } catch (ExportLimitReached $e) {
            expect($e->reason)->toBe(ExportLimitReached::USER_BUSY);
        }
    });
});

it('holds the lease from guarded() until the wrapped closure finishes, then frees it', function () {
    $run = $this->guard->guarded(1, fn () => 'streamed');

    expect(fn () => $this->guard->guarded(1, fn () => null))->toThrow(ExportLimitReached::class, 'لديك تصدير قيد التنفيذ');
    expect($run())->toBe('streamed');
    expect($this->guard->run(1, fn () => 'again'))->toBe('again');
});

it('frees the lease of a guarded closure that throws', function () {
    $run = $this->guard->guarded(1, fn () => throw new RuntimeException('writer failed'));

    expect($run)->toThrow(RuntimeException::class);
    expect($this->guard->run(1, fn () => 'again'))->toBe('again');
});
