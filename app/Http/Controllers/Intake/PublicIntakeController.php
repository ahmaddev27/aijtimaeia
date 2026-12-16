<?php

namespace App\Http\Controllers\Intake;

use App\Enums\Currency;
use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\IntakeVerificationOutcome;
use App\Enums\MaritalStatus;
use App\Exceptions\IntakeSubmissionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Intake\SubmitMemberRequestRequest;
use App\Http\Requests\Intake\VerifyIntakeRequest;
use App\Services\Intake\IntakeVerificationService;
use App\Services\Intake\MemberPrefillService;
use App\Services\Intake\MemberRequestService;
use App\Services\Intake\PublicLetterheadService;
use App\Services\Intake\TicketCodeCodec;
use App\Support\ClientSource;
use App\Support\VerifiedIntakeSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The public request link: check the ticket and the identity, open the form prefilled from the registry, save, say thanks. */
class PublicIntakeController extends Controller
{
    public function __construct(
        private readonly PublicLetterheadService $letterhead,
        private readonly TicketCodeCodec $codec,
    ) {}

    public function start(Request $request): Response
    {
        $this->state($request)->clearDone();
        Inertia::clearHistory();

        return $this->page('intake/start', [
            'verify_url' => route('intake.public.verify', [], false),
            'code_digits' => $this->codec->digits(),
        ]);
    }

    public function verify(VerifyIntakeRequest $request, IntakeVerificationService $verification): RedirectResponse
    {
        $result = $verification->verify($request->code(), $request->nationalId(), ClientSource::key($request));

        if (! $result->isVerified()) {
            return to_route('intake.public.start')->withErrors(['verification' => $result->outcome->label()]);
        }

        $this->state($request)->remember((int) $result->ticketId, (int) $result->personId);

        return to_route('intake.public.form');
    }

    public function form(Request $request, MemberPrefillService $prefill): Response|RedirectResponse
    {
        $state = $this->state($request);
        $verified = $state->current();

        if ($verified === null) {
            return $this->startAgain($request);
        }

        $values = $prefill->forVerified($verified['ticket_id'], $verified['person_id']);

        if ($values === null) {
            $state->forget();

            return $this->restart(IntakeVerificationOutcome::Failed);
        }

        // The registry's values must not sit readable in the history of a shared device.
        Inertia::encryptHistory();

        return $this->page('intake/form', [
            'prefill' => $values,
            'submit_url' => route('intake.public.submit', [], false),
            'options' => $this->options(),
        ]);
    }

    public function submit(SubmitMemberRequestRequest $request, MemberRequestService $requests): RedirectResponse
    {
        $state = $this->state($request);
        $verified = $state->current();

        if ($verified === null) {
            return $this->restart(IntakeVerificationOutcome::Failed);
        }

        try {
            $requests->submit($verified['ticket_id'], $verified['person_id'], $request->toData());
        } catch (IntakeSubmissionRefused $refused) {
            $state->forget();

            return $this->restart($refused->closed ? IntakeVerificationOutcome::Closed : IntakeVerificationOutcome::Failed);
        }

        $state->markDone();

        return to_route('intake.public.done');
    }

    public function done(Request $request): Response|RedirectResponse
    {
        if (! $this->state($request)->isDone()) {
            return to_route('intake.public.start');
        }

        Inertia::clearHistory();

        return $this->page('intake/done', []);
    }

    private function state(Request $request): VerifiedIntakeSession
    {
        return new VerifiedIntakeSession($request->session());
    }

    /** A submit with invalid fields lands on the form: when the check ran out meanwhile, the start page has to say so. */
    private function startAgain(Request $request): RedirectResponse
    {
        $redirect = to_route('intake.public.start');

        return $request->session()->has('errors')
            ? $redirect->withErrors(['verification' => __('intake_public.errors.session_expired')])
            : $redirect;
    }

    private function restart(IntakeVerificationOutcome $outcome): RedirectResponse
    {
        Inertia::clearHistory();

        return to_route('intake.public.start')->withErrors(['verification' => $outcome->label()]);
    }

    /**
     * @param  array<string, mixed>  $props
     */
    private function page(string $component, array $props): Response
    {
        $letterhead = $this->letterhead->exists() ? route('intake.public.letterhead', [], false) : null;

        return Inertia::render($component, ['letterhead_url' => $letterhead, ...$props]);
    }

    /** @return array<string, list<array{value: string, label: string}>> */
    private function options(): array
    {
        $pairs = fn (array $cases): array => array_map(fn ($case): array => ['value' => $case->value, 'label' => $case->label()], $cases);

        return [
            'genders' => $pairs(Gender::cases()),
            'marital_statuses' => $pairs(MaritalStatus::cases()),
            'housing_types' => $pairs(HousingType::cases()),
            'currencies' => $pairs(Currency::cases()),
        ];
    }
}
