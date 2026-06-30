<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DashboardIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'period' => ['nullable', Rule::in(['7d', '30d', '90d'])],
        ];
    }

    /**
     * Override validated() to merge the default period (30d).
     * This ensures $request->validated()['period'] is always one of the
     * three allowed values even when the param is absent from the request.
     */
    public function validated($key = null, $default = null): array
    {
        return array_merge(['period' => '30d'], parent::validated($key, $default));
    }
}
