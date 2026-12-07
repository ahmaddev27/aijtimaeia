<?php

namespace Database\Factories;

use App\Enums\IntakeTicketStatus;
use App\Models\Governorate;
use App\Models\IntakeTicket;
use App\Services\Intake\TicketCodeCodec;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<IntakeTicket> */
class IntakeTicketFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $codec = app(TicketCodeCodec::class);
        $code = $codec->generate();

        return [
            'governorate_id' => Governorate::factory(),
            'period' => now(config('app.business_timezone'))->startOfMonth()->toDateString(),
            'code_hmac' => $codec->hash($code),
            'active_code_hmac' => $codec->hash($code),
            'code_encrypted' => $codec->encrypt($code),
            'expires_at' => now()->addDays(30),
            'status' => IntakeTicketStatus::Active,
        ];
    }

    /** Only an active ticket holds its number in the unique pool. */
    public function configure(): static
    {
        return $this->afterMaking(function (IntakeTicket $ticket): void {
            if ($ticket->status !== IntakeTicketStatus::Active) {
                $ticket->active_code_hmac = null;
            }
        });
    }

    /** A ticket whose number is known to the test. */
    public function withCode(string $code): static
    {
        $codec = app(TicketCodeCodec::class);

        return $this->state(['code_hmac' => $codec->hash($code), 'active_code_hmac' => $codec->hash($code), 'code_encrypted' => $codec->encrypt($code)]);
    }

    public function status(IntakeTicketStatus $status): static
    {
        return $this->state(['status' => $status]);
    }

    public function expired(): static
    {
        return $this->state(['expires_at' => now()->subDay()]);
    }
}
