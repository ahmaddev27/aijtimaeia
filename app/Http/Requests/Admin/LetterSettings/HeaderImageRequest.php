<?php

namespace App\Http\Requests\Admin\LetterSettings;

use App\Services\Settings\HeaderImageValidator;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class HeaderImageRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['image' => ['bail', 'required', 'file', $this->realBytes()]];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('letter_settings.attributes');
    }

    /** The uploaded bytes as a data URI; the upload itself is only read, never moved or stored. */
    public function dataUri(): string
    {
        return app(HeaderImageValidator::class)->toDataUri($this->bytes());
    }

    private function bytes(): string
    {
        $file = $this->file('image');

        return $file instanceof UploadedFile ? (string) file_get_contents($file->getRealPath()) : '';
    }

    private function realBytes(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $problem = app(HeaderImageValidator::class)->problem($this->bytes());

            if ($problem !== null) {
                $fail($problem);
            }
        };
    }
}
