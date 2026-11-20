<?php

namespace Tests\Support;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Test job that records the queue it ran from. */
class RecordQueueJob implements ShouldQueue
{
    use Queueable;

    /** @var list<string> */
    public static array $ran = [];

    public function __construct(private readonly string $label) {}

    public function handle(): void
    {
        self::$ran[] = $this->label;
    }
}
