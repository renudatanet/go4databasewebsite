<?php

namespace App\AeoMonitor\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ApplyFixRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // behind the admin login and the AEO Monitor permission
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'value' => ['required', 'string', 'max:2000'],
            'current' => ['nullable', 'string', 'max:65000'],
        ];
    }
}
