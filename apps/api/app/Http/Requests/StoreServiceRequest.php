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
            // required: every service MUST be tied to a product so its sale
            // depends on the product's stock. Rule::exists with whereNull('deleted_at')
            // rejects trashed product ids (string 'exists:products,id' bypasses SoftDeletes).
            'required_product_id' => ['required', Rule::exists('products', 'id')->whereNull('deleted_at')],
        ];
    }
}
