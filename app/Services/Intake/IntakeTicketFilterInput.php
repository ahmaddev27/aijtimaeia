<?php

namespace App\Services\Intake;

use App\Enums\IntakeTicketDisplayStatus;
use App\Enums\Permission;
use App\Models\User;
use App\Services\Search\SearchQueryClassifier;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The filters of the ticket list, as request input: one definition of their rules and of how they become an
 * `IntakeTicketFilters`, shared by the list page and the log export so both always filter the same way.
 */
final class IntakeTicketFilterInput
{
    public function __construct(
        private readonly TicketCodeCodec $codec,
        private readonly SearchQueryClassifier $classifier,
    ) {}

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'governorate_id' => ['nullable', 'integer', 'exists:governorates,id'],
            'status' => ['nullable', Rule::enum(IntakeTicketDisplayStatus::class)],
            'code' => ['nullable', $this->codeRule(...)],
            'batch_id' => ['nullable', 'integer', 'min:1'],
            'person' => ['nullable', 'string', 'max:100'],
            'created_by' => ['nullable', 'integer', 'min:1'],
            'used_from' => ['nullable', 'date_format:Y-m-d'],
            'used_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:used_from'],
        ];
    }

    /**
     * Who used a ticket is a person of the registry: only a user who may see persons can search by them.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function assertAllowed(User $user, array $input): void
    {
        filled($input['person'] ?? null) && ! $user->can(Permission::PersonsView->value)
            && throw ValidationException::withMessages(['person' => __('intake.errors.person_filter_forbidden')]);
    }

    /** @param  array<string, mixed>  $input  validated */
    public function filters(array $input, CarbonImmutable $period): IntakeTicketFilters
    {
        return new IntakeTicketFilters(
            $period,
            $this->integer($input, 'governorate_id'),
            IntakeTicketDisplayStatus::tryFrom((string) ($input['status'] ?? '')),
            filled($input['code'] ?? null) ? (string) $input['code'] : null,
            $this->integer($input, 'batch_id'),
            filled($input['person'] ?? null) ? $this->classifier->classify((string) $input['person']) : null,
            $this->integer($input, 'created_by'),
            filled($input['used_from'] ?? null) ? (string) $input['used_from'] : null,
            filled($input['used_to'] ?? null) ? (string) $input['used_to'] : null,
        );
    }

    /** The same rule as the public check: 8 digits up to the configured length, so an issued 8-digit ticket is still found. */
    private function codeRule(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! $this->codec->isWellFormed($value)) {
            $fail('validation.digits_between')->translate(['min' => TicketCodeCodec::MIN_DIGITS, 'max' => $this->codec->digits()]);
        }
    }

    /** @param  array<string, mixed>  $input */
    private function integer(array $input, string $key): ?int
    {
        return filled($input[$key] ?? null) ? (int) $input[$key] : null;
    }
}
