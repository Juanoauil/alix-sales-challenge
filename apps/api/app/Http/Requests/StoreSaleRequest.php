<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * StoreSaleRequest — payload-shape validation only.
 * Business rules (stock, 3-clients cap, daily_sequence) belong to SaleService (ADR-3).
 *
 * NOTE: Rule::exists('clients', 'id')->whereNull('deleted_at') is the canonical
 * pattern for rejecting soft-deleted entities. The string-form 'exists:clients,id,deleted_at,NULL'
 * bypasses SoftDeletes on Postgres (goes through DB::table(), no global scope).
 * ADR correction: use Rule::exists() with explicit whereNull() — entity-crud proven pattern.
 *
 * NO unit_price in the request — the Service snapshots price from the live entity (ADR-5).
 */
class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'client_id'          => ['required', 'integer', Rule::exists('clients', 'id')->whereNull('deleted_at')],
            'sale_date'          => ['required', 'date', 'before_or_equal:today'],
            'items'              => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at'), 'required_without:items.*.service_id'],
            'items.*.service_id' => ['nullable', 'integer', Rule::exists('services', 'id')->whereNull('deleted_at'), 'required_without:items.*.product_id'],
            'items.*.quantity'   => ['required', 'integer', 'min:1'],
        ];
    }
}
