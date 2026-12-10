<?php

namespace App\AeoMonitor\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class MuteIssueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // behind the admin login and the AEO Monitor permission
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:255']];
    }

    public function messages(): array
    {
        return ['reason.required' => __('Say why this problem is muted, so the next person knows.')];
    }
}
