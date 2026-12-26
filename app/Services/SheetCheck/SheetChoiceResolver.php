<?php

namespace App\Services\SheetCheck;

use App\Enums\SheetCheckNote;

/** Applies what the user chose, only while the list they chose from is still the list. */
final class SheetChoiceResolver
{
    /** @param  array{ref: string, token: string}|null  $choice */
    public function apply(SheetDraftEntity $draft, ?array $choice): void
    {
        if ($draft->candidates !== []) {
            $draft->choiceToken = $this->token($draft);
        }

        if ($choice === null) {
            return;
        }

        $nobody = $choice['ref'] === SheetCheckOptions::NOBODY;
        $chosen = $this->offered($draft, $choice['ref']);
        if ($draft->choiceToken === null || ! hash_equals($draft->choiceToken, $choice['token']) || (! $nobody && $chosen === null)) {
            $draft->note(SheetCheckNote::ChoiceStale);

            return;
        }

        $draft->reopen();
        $draft->choice = $choice['ref'];
        if ($chosen === null) {
            $draft->note(SheetCheckNote::ChosenNone);
            $draft->notFound();

            return;
        }

        $draft->note(SheetCheckNote::ChosenByUser);
        $draft->tie($chosen, SheetRowResult::BY_CHOICE);
    }

    /** A digest of the row and of who is offered for it, so a choice does not outlive a payment or a new namesake. */
    public function token(SheetDraftEntity $draft): string
    {
        $list = array_map(fn (array $candidate): array => [$candidate['entity']->ref, $candidate['entity']->paid()], $draft->candidates);

        return substr(hash('sha256', json_encode([$draft->row->key, $draft->row->id, $list], JSON_THROW_ON_ERROR)), 0, 16);
    }

    private function offered(SheetDraftEntity $draft, string $ref): ?SheetEntity
    {
        foreach ($draft->candidates as $candidate) {
            if ($candidate['entity']->ref === $ref) {
                return $candidate['entity'];
            }
        }

        return null;
    }
}
