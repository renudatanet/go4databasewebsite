<?php

namespace App\AeoMonitor\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class QuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // behind the admin login and the AEO Monitor permission
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'min:5', 'max:500'],
            'topic' => ['nullable', 'string', 'max:60'],
            'sort' => ['nullable', 'integer', 'between:0,9999'],
            'active' => ['nullable', 'boolean'],
        ];
    }

    /** @return array{question: string, topic: ?string, sort: int, active: bool} */
    public function values(): array
    {
        return [
            'question' => trim(strip_tags((string) $this->input('question'))),
            'topic' => trim(strip_tags((string) $this->input('topic', ''))) ?: null,
            'sort' => (int) $this->input('sort', 0),
            'active' => $this->boolean('active'),
        ];
    }
}
