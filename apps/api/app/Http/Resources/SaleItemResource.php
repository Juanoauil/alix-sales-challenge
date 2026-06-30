<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * SaleItemResource — formats a single sale line item.
 *
 * ADR-5: exposes snapshot fields (item_name, unit_price, subtotal).
 * ADR-8: product and service relations resolved via withTrashed(); null-safe.
 */
class SaleItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'product_id' => $this->product_id,
            'service_id' => $this->service_id,
            'item_name'  => $this->item_name,
            'quantity'   => $this->quantity,
            'unit_price' => $this->unit_price,
            'subtotal'   => $this->subtotal,
            'product'    => $this->whenLoaded('product', fn () => $this->product
                ? ['id' => $this->product->id, 'name' => $this->product->name]
                : null
            , null),
            'service'    => $this->whenLoaded('service', fn () => $this->service
                ? ['id' => $this->service->id, 'name' => $this->service->name]
                : null
            , null),
        ];
    }
}
