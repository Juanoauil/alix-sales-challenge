<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'                => ['sometimes', 'required', 'string', 'max:255'],
            'description'         => ['sometimes', 'nullable', 'string'],
            'price'               => ['sometimes', 'numeric', 'min:0'],
            // sometimes + nullable: allows PATCH to set required_product_id to null (detach).
            // Rule::exists with whereNull('deleted_at') — same reasoning as StoreServiceRequest:
            // string 'exists:products,id' bypasses SoftDeletes scope; trashed Products must return 422.
            'required_product_id' => ['sometimes', 'nullable', Rule::exists('products', 'id')->whereNull('deleted_at')],
        ];
    }
}
