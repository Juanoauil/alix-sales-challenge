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
            // sometimes + required: PATCH may omit the field, but if present it MUST be a valid product id.
            // Detaching via null is no longer allowed — every service is tied to a product.
            'required_product_id' => ['sometimes', 'required', Rule::exists('products', 'id')->whereNull('deleted_at')],
        ];
    }
}
