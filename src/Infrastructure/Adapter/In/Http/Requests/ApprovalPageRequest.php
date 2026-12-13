<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Tetranyble\Approval\Application\Identity\PublicUuid;

class ApprovalPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'before' => ['sometimes', 'string', static function (string $attribute, mixed $value, \Closure $fail): void {
                if (! PublicUuid::valid($value)) {
                    $fail('The '.$attribute.' must be a canonical uppercase ULID.');
                }
            }],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function limit(): int
    {
        return (int) ($this->validated('limit') ?? 20);
    }

    public function before(): ?string
    {
        $value = $this->validated('before');

        return $value === null ? null : (string) $value;
    }
}
