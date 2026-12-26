<?php

namespace App\Services\Correspondences;

/**
 * One line of a stored letter as its page and its save read it: what the letter holds (`$nationalId` to `$task`), and
 * beside it what the study and the registry have today, which fills what the letter does not. A humanitarian case's
 * line has no study, so nothing fills it. `$task` null was never set; '' was emptied on purpose.
 */
final readonly class EditableLetterLine
{
    public function __construct(
        public int $id,
        public string $amount,
        public string $currency,
        public string $fullName,
        public string $nationalId,
        public ?string $phone,
        public ?string $gender,
        public ?string $task,
        public ?int $studyId = null,
        public ?int $externalCaseId = null,
        public ?int $personId = null,
        public ?string $studyTask = null,
        public ?int $governorateId = null,
        public string $registryNationalId = '',
        public ?string $registryPhone = null,
        public bool $studyDeleted = false,
        public bool $personDeleted = false,
    ) {}

    /** Only then is the person's role in the registry worth reading. */
    public function needsRegistryRole(): bool
    {
        return $this->studyId !== null && $this->personId !== null && $this->task === null && $this->studyTask === null;
    }

    /** The line with every empty value completed that a new letter would get today. */
    public function filled(?string $registryRole): self
    {
        if ($this->studyId === null) {
            return $this;
        }

        return $this->with(
            $this->task ?? $this->studyTask ?? $registryRole,
            $this->nationalId === '' ? $this->registryNationalId : $this->nationalId,
            $this->phone === null || $this->phone === '' ? $this->registryPhone : $this->phone,
        );
    }

    public function withTask(string $task): self
    {
        return $this->with($task, $this->nationalId, $this->phone);
    }

    /** @return array{id: int, task: string|null, national_id: string, phone: string|null} the columns a save may write */
    public function texts(): array
    {
        return ['id' => $this->id, 'task' => $this->task, 'national_id' => $this->nationalId, 'phone' => $this->phone];
    }

    private function with(?string $task, string $nationalId, ?string $phone): self
    {
        return new self(
            $this->id,
            $this->amount,
            $this->currency,
            $this->fullName,
            $nationalId,
            $phone,
            $this->gender,
            $task,
            $this->studyId,
            $this->externalCaseId,
            $this->personId,
            $this->studyTask,
            $this->governorateId,
            $this->registryNationalId,
            $this->registryPhone,
            $this->studyDeleted,
            $this->personDeleted,
        );
    }
}
