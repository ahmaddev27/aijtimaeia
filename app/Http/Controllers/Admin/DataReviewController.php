<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DataReviewResolution;
use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DataReviews\IndexDataReviewsRequest;
use App\Http\Requests\Admin\DataReviews\ResolveDataReviewRequest;
use App\Http\Resources\Admin\DataReviewResource;
use App\Services\DataReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataReviewController extends Controller
{
    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function __construct(private readonly DataReviewService $reviews) {}

    public function index(IndexDataReviewsRequest $request): Response
    {
        $filters = $request->filters();

        return Inertia::render('admin/data-reviews/index', [
            'reviews' => DataReviewResource::collection($this->reviews->list($filters)),
            'filters' => $filters->toQuery(),
            'status' => $request->session()->get('status'),
            'options' => [
                'statuses' => $this->options(DataReviewStatus::cases()),
                'types' => $this->options(DataReviewType::cases()),
                'resolutions' => $this->options(DataReviewResolution::cases()),
                'fields' => collect(trans('data_reviews.fields'))
                    ->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])
                    ->values(),
            ],
        ]);
    }

    public function export(IndexDataReviewsRequest $request): StreamedResponse
    {
        $filters = $request->filters();
        $exporter = (string) $request->user()?->name;

        return response()->streamDownload(
            $this->reviews->guardedExport($filters, $exporter, (int) $request->user()?->getAuthIdentifier()),
            'data-reviews-'.Carbon::now()->format('Ymd-His').'.xlsx',
            ['Content-Type' => self::XLSX, 'Cache-Control' => 'no-store'],
        );
    }

    public function resolve(ResolveDataReviewRequest $request, int $review): RedirectResponse
    {
        $resolution = $request->resolution();

        $this->reviews->resolve(
            $review, $resolution, $request->validated('value'), $request->validated('note'), (int) $request->user()?->id,
        );

        return back()->with('status', trans($resolution === DataReviewResolution::Dismissed ? 'data_reviews.dismissed' : 'data_reviews.resolved'));
    }

    /**
     * @param  list<DataReviewStatus|DataReviewType|DataReviewResolution>  $cases
     * @return list<array{value: string, label: string}>
     */
    private function options(array $cases): array
    {
        return array_map(fn ($case): array => ['value' => $case->value, 'label' => $case->label()], $cases);
    }
}
