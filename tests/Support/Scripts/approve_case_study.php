<?php

/*
 * Test-only entry point of the concurrent-approval test. It is not an artisan command and not a route: the test starts
 * several copies with Process::pool(), all approving the same study as the same user.
 *
 * Usage: php approve_case_study.php <study id> <user id>
 * Prints "approved" when this process made the change, "refused" when the transition rule turned it down.
 */

use App\Exceptions\InvalidStatusTransition;
use App\Models\User;
use App\Services\DisbursementService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;

require __DIR__.'/../../../vendor/autoload.php';

$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! str_contains((string) config('database.connections.mysql.database'), '_testing')) {
    fwrite(STDERR, "refusing to run outside a testing database\n");
    exit(2);
}

Queue::fake(); // the dashboard refresh is not under test here

[, $studyId, $userId] = $argv;
$actor = User::query()->findOrFail((int) $userId);
Auth::setUser($actor);

try {
    $app->make(DisbursementService::class)->approve((int) $studyId, $actor, '100.00', 'USD');
    echo "approved\n";
} catch (InvalidStatusTransition) {
    echo "refused\n";
}
