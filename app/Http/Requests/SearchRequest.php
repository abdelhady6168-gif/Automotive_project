<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the search overlay's query string: /search?q=...
 * If validation fails, Laravel automatically answers with a 422 response
 * (as JSON, because the overlay asks for JSON).
 */
class SearchRequest extends FormRequest
{
    /** The search is public; anyone may use it. */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** The validated search text, or null when empty. */
    public function searchTerm(): ?string
    {
        return $this->validated('q');
    }
}
