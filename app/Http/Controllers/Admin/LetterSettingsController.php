<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LetterSettings\HeaderImageRequest;
use App\Http\Requests\Admin\LetterSettings\NextOutgoingNumberRequest;
use App\Http\Requests\Admin\LetterSettings\UpdateLetterSettingsRequest;
use App\Services\Settings\NextOutgoingNumberService;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LetterSettingsController extends Controller
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly NextOutgoingNumberService $nextNumber,
    ) {}

    public function edit(): Response
    {
        $letter = $this->settings->letter();

        return Inertia::render('admin/letter-settings/index', [
            'settings' => [
                'signatory_name' => $letter->signatoryName,
                'recipient_name' => $letter->recipientName,
                'recipient_title' => $letter->recipientTitle,
                'second_signatory_name' => $letter->secondSignatoryName,
                'second_signatory_title' => $letter->secondSignatoryTitle,
                'header_mode' => $letter->headerMode,
                'paper_size' => $letter->paperSize,
                'max_pdf_rows' => (int) $this->settings->get(SettingsService::MAX_PDF_ROWS),
            ],
            'recipient_set' => $letter->recipientIsSet(),
            'has_header_image' => $this->settings->headerImage() !== null,
            'next_number' => $this->nextNumber->current(),
        ]);
    }

    public function update(UpdateLetterSettingsRequest $request): RedirectResponse
    {
        $this->settings->update($request->settingValues(), $request->user()?->id);

        return back();
    }

    public function storeHeaderImage(HeaderImageRequest $request): RedirectResponse
    {
        $this->settings->setHeaderImage($request->dataUri(), $request->user()?->id);

        return back();
    }

    public function destroyHeaderImage(Request $request): RedirectResponse
    {
        $this->settings->clearHeaderImage($request->user()?->id);

        return back();
    }

    public function setNextNumber(NextOutgoingNumberRequest $request): RedirectResponse
    {
        $this->nextNumber->set($request->number());

        return back();
    }
}
