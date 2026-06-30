<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'                => ['required', 'string', 'max:255'],
            'description'         => ['nullable', 'string'],
            'price'               => ['required', 'numeric', 'min:0'],
            // nullable: required_product_id is optional (ADR-B5).
            // Rule::exists with whereNull('deleted_at') is required — the string form 'exists:products,id'
            // uses DB::table directly and bypasses the Eloquent SoftDeletes global scope (does NOT exclude trashed).
            // This ensures: sending a trashed Product's id returns 422.
            // Spec scenario: "Update with soft-deleted product FK returns 422".
            'required_product_id' => ['nullable', Rule::exists('products', 'id')->whereNull('deleted_at')],
        ];
    }
}
