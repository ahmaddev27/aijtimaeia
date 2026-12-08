<?php

namespace App\Console\Commands;

use App\Services\Intake\IntakeTicketService;
use Illuminate\Console\Command;

class ReleaseExpiredIntakeCodes extends Command
{
    protected $signature = 'intake:release-expired-codes';

    protected $description = 'Free the six-digit numbers of expired intake tickets so they can be drawn again';

    public function handle(IntakeTicketService $tickets): int
    {
        $this->info('Released '.$tickets->releaseExpiredCodes().' expired ticket numbers.');

        return self::SUCCESS;
    }
}
