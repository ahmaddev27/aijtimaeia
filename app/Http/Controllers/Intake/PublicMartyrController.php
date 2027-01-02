<?php

namespace App\Http\Controllers\Intake;

use App\Exceptions\MartyrSubmissionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Intake\VerifyIntakeRequest;
use App\Http\Requests\Martyrs\SubmitMartyrRequest;
use App\Services\Intake\PublicLetterheadService;
use App\Services\Martyrs\MartyrLookupService;
use App\Services\Martyrs\MartyrOptionsService;
use App\Services\Martyrs\MartyrUpdateService;
use App\Support\ClientSource;
use App\Support\VerifiedMartyrSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The public martyr link: type the national id, complete the stored data, send it once. */
class PublicMartyrController extends Controller
{
    public function __construct(private readonly PublicLetterheadService $letterhead) {}

    public function start(Request $request): Response
    {
        $this->state($request)->clearDone();
        Inertia::clearHistory();

        return $this->page('intake/martyr-start', ['verify_url' => route('intake.public.martyrs.verify', [], false)]);
    }

    public function verify(VerifyIntakeRequest $request, MartyrLookupService $lookup): RedirectResponse
    {
        $result = $lookup->verify($request->nationalId(), ClientSource::key($request));

        if ($result->martyrId === null) {
            return $this->restart((string) $result->message);
        }

        $this->state($request)->remember($result->martyrId);

        return to_route('intake.public.martyrs.form');
    }

    public function form(Request $request, MartyrLookupService $lookup, MartyrOptionsService $options): Response|RedirectResponse
    {
        $state = $this->state($request);
        $martyrId = $state->current();

        if ($martyrId === null) {
            return $this->startAgain($request);
        }

        $form = $lookup->openForm($martyrId);

        if ($form === null) {
            $state->forget();

            return $this->restart((string) __('martyrs_public.errors.already_sent'));
        }

        // The stored values must not sit readable in the history of a shared device.
        Inertia::encryptHistory();

        return $this->page('intake/martyr-form', [
            ...$form,
            'submit_url' => route('intake.public.martyrs.submit', [], false),
            'options' => $options->options(),
        ]);
    }

    public function submit(SubmitMartyrRequest $request, MartyrUpdateService $updates): RedirectResponse
    {
        $state = $this->state($request);
        $martyrId = $state->current();

        if ($martyrId === null) {
            return $this->restart((string) __('martyrs_public.errors.session_expired'));
        }

        try {
            $updates->submit($martyrId, $request->toData());
        } catch (MartyrSubmissionRefused) {
            $state->forget();

            return $this->restart((string) __('martyrs_public.errors.already_sent'));
        }

        $state->markDone();

        return to_route('intake.public.martyrs.done');
    }

    public function done(Request $request): Response|RedirectResponse
    {
        if (! $this->state($request)->isDone()) {
            return to_route('intake.public.martyrs.start');
        }

        Inertia::clearHistory();

        return $this->page('intake/martyr-done', []);
    }

    private function state(Request $request): VerifiedMartyrSession
    {
        return new VerifiedMartyrSession($request->session());
    }

    /** A submit with invalid fields lands on the form: when the check ran out meanwhile, the start page has to say so. */
    private function startAgain(Request $request): RedirectResponse
    {
        return $request->session()->has('errors')
            ? $this->restart((string) __('martyrs_public.errors.session_expired'))
            : to_route('intake.public.martyrs.start');
    }

    private function restart(string $message): RedirectResponse
    {
        Inertia::clearHistory();

        return to_route('intake.public.martyrs.start')->withErrors(['verification' => $message]);
    }

    /**
     * @param  array<string, mixed>  $props
     */
    private function page(string $component, array $props): Response
    {
        $letterhead = $this->letterhead->exists() ? route('intake.public.letterhead', [], false) : null;

        return Inertia::render($component, ['letterhead_url' => $letterhead, ...$props]);
    }
}
