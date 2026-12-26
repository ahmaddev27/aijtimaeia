<?php

/*
 * Test-only entry point of the concurrent-edit test. It is not an artisan command and not a route: the test starts
 * several copies with Process::pool(), each sending one save of a disbursed study through the HTTP kernel, so the
 * test depends on the route and not on the service behind it.
 *
 * Usage: php edit_disbursed_study.php <study id> <user id> <the request body as base64 JSON>
 * Prints "saved" when the save was accepted, "refused <key>" for a validation refusal, else the status.
 */

use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;

require __DIR__.'/../../../vendor/autoload.php';

$app = require __DIR__.'/../../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

if (! str_contains((string) config('database.connections.mysql.database'), '_testing')) {
    fwrite(STDERR, "refusing to run outside a testing database\n");
    exit(2);
}

Queue::fake(); // the dashboard refresh is not under test here

[, $studyId, $userId, $body] = $argv;
// No request is bound before the kernel handles one, and the guard and route() both need it.
$app->instance('request', Request::create((string) config('app.url')));
Auth::setUser(User::query()->findOrFail((int) $userId));

$request = Request::create(
    route('case-studies.update', (int) $studyId),
    'PUT',
    server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
    content: (string) base64_decode($body, true),
);
$response = $kernel->handle($request);
$status = $response->getStatusCode();

if ($status < 400) {
    echo "saved\n";

    return;
}

$errors = json_decode((string) $response->getContent(), true)['errors'] ?? [];
echo $status === 422 ? 'refused '.implode(',', array_keys($errors))."\n" : $status.' '.$response->getContent()."\n";
