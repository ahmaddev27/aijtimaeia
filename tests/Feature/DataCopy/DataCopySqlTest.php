<?php

use App\Models\User;
use App\Services\Backup\MysqldumpCommand;
use App\Services\DataCopy\DataCopyFailedException;
use App\Services\DataCopy\SqlDumpStreamer;
use App\Services\Export\ExportConcurrencyGuard;
use App\Support\BusinessTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Exceptions\StreamedResponseException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\DataCopyFixtures;

uses(RefreshDatabase::class);

/** A streamer that sends a small gzip stream instead of running mysqldump, or fails like a broken dump. */
function fakeDump(?Throwable $failure = null): void
{
    app()->instance(SqlDumpStreamer::class, new class(new MysqldumpCommand, $failure) extends SqlDumpStreamer
    {
        public function __construct(MysqldumpCommand $dump, private readonly ?Throwable $failure)
        {
            parent::__construct($dump);
        }

        public function stream(callable $emit): void
        {
            $emit(gzencode('-- CREATE TABLE persons'));

            if ($this->failure !== null) {
                throw $this->failure;
            }
        }
    });
}

beforeEach(function () {
    $this->user = DataCopyFixtures::copier();
    $this->confirmed = ['auth.password_confirmed_at' => time()];
});

it('streams the gzip dump uncached with the date in the file name', function () {
    fakeDump();

    $response = $this->actingAs($this->user)->withSession($this->confirmed)->get(route('admin.data-copy.sql'));
    $content = $response->streamedContent();

    $response->assertOk();
    expect(gzdecode($content))->toContain('CREATE TABLE persons')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Content-Type'))->toContain('application/gzip')
        ->and($response->headers->get('Content-Disposition'))->toContain('data-copy-'.BusinessTime::now()->format('Ymd'))->toContain('.sql.gz');
});

it('writes one audit entry with the format and the counts', function () {
    fakeDump();
    DataCopyFixtures::seedRegistry();

    $this->actingAs($this->user)->withSession($this->confirmed)->get(route('admin.data-copy.sql'))->streamedContent();

    $entry = Activity::query()->where('log_name', 'export')->sole();
    // The SQL copy counts every row, the deleted person and their role included.
    expect($entry->properties['type'])->toBe('data_copy')
        ->and($entry->properties['format'])->toBe('sql')
        ->and($entry->properties['persons'])->toBe(4)
        ->and($entry->properties['person_roles'])->toBe(3)
        ->and($entry->properties['rows'])->toBe(7);
});

it('answers 403 without the permission and redirects to the password confirmation without it', function () {
    fakeDump();

    $this->actingAs(User::factory()->create())->get(route('admin.data-copy.sql'))->assertForbidden();
    $this->actingAs($this->user)->get(route('admin.data-copy.sql'))->assertRedirect(route('password.confirm'));
    expect(Activity::query()->where('log_name', 'export')->count())->toBe(0);
});

it('refuses with 429 while the user has an export running and audits the refusal', function () {
    fakeDump();
    $lease = app(ExportConcurrencyGuard::class)->lease($this->user->id);

    $this->actingAs($this->user)->withSession($this->confirmed)->get(route('admin.data-copy.sql'))->assertStatus(429);
    $lease->release();

    $entry = Activity::query()->where('log_name', 'export')->sole();
    expect($entry->properties['refused'])->toBe('user_busy')->and($entry->properties['format'])->toBe('sql');
});

it('frees the lock and keeps the audit entry when the dump fails', function () {
    fakeDump(new DataCopyFailedException('mysqldump failed (exit 2)'));

    $response = $this->actingAs($this->user)->withSession($this->confirmed)->get(route('admin.data-copy.sql'));

    expect(fn () => $response->streamedContent())->toThrow(StreamedResponseException::class)
        ->and(Activity::query()->where('log_name', 'export')->where('properties->format', 'sql')->count())->toBe(1)
        ->and(app(ExportConcurrencyGuard::class)->run($this->user->id, fn () => 'free'))->toBe('free');
});

it('does not serve the data copy through the shared export route', function () {
    $this->actingAs($this->user)->withSession($this->confirmed)->get(route('exports.download', ['type' => 'data_copy']))->assertNotFound();
});
