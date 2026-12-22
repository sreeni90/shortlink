<?php

namespace App\Http\Requests;

use App\ShortLinks\Alias;
use App\ShortLinks\Destination;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Validates the link form. Only the fields listed here can reach an action:
 * status, suspension, revision and owner are never taken from a request.
 */
class ShortLinkRequest extends FormRequest
{
    public const EXPIRY_FORMAT = 'Y-m-d\TH:i';

    protected function prepareForValidation(): void
    {
        $this->merge([
            'destination' => trim((string) $this->input('destination')),
            'alias' => Alias::normalize($this->input('alias')),
        ]);
    }

    public function rules(): array
    {
        $creating = $this->isMethod('POST');

        $rules = [
            'destination' => ['required', 'string', 'max:'.Destination::MAX_LENGTH, function (string $attribute, mixed $value, Closure $fail) {
                if ($problem = Destination::problem((string) $value)) {
                    $fail($problem);
                }
            }],
            'expires_at' => ['nullable', 'date_format:'.self::EXPIRY_FORMAT],
        ];

        if ($creating) {
            $rules['alias'] = ['nullable', 'string', 'max:40', function (string $attribute, mixed $value, Closure $fail) {
                if ($value !== '' && ! Alias::isValid((string) $value)) {
                    $fail('Use 4–40 lowercase letters, digits and dashes. Start and end with a letter or digit.');
                }
            }];
            $rules['password'] = ['nullable', 'string', 'min:4', 'max:200'];
            $rules['creation_key'] = ['nullable', 'uuid'];
            $rules['domain'] = ['nullable', 'integer'];
        } else {
            $rules['password_action'] = ['required', Rule::in(['keep', 'set', 'remove'])];
            $rules['password'] = ['nullable', 'required_if:password_action,set', 'string', 'min:4', 'max:200'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'expires_at.date_format' => 'Enter the expiry as a date and time.',
            'password.required_if' => 'Enter the new password, or keep the current one.',
        ];
    }

    /** The expiry entered in the workspace timezone, as a UTC instant. */
    public function expiresAt(): ?Carbon
    {
        $value = $this->validated('expires_at');
        if (! $value) {
            return null;
        }

        $timezone = app(CurrentWorkspace::class)->workspace?->timezone ?: 'UTC';

        return Carbon::createFromFormat(self::EXPIRY_FORMAT, $value, $timezone)->seconds(0)->utc();
    }
}
