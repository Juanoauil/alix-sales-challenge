<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ServiceResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->id,
            'name'                => $this->name,
            'description'         => $this->description,
            'price'               => $this->price,
            'required_product_id' => $this->required_product_id,
            // whenLoaded: only serializes the relation when it was eager-loaded (ADR-B9).
            // Graceful null: if the Product is soft-deleted, Eloquent eager-load resolves it to null —
            // this closure receives null and we return null, satisfying the spec scenario
            // "List when referenced product is soft-deleted → required_product: null".
            'required_product'    => $this->whenLoaded(
                'requiredProduct',
                fn () => $this->requiredProduct !== null
                    ? [
                        'id'    => $this->requiredProduct->id,
                        'name'  => $this->requiredProduct->name,
                        'stock' => $this->requiredProduct->stock,
                    ]
                    : null
            ),
            'created_at'          => $this->created_at,
            'updated_at'          => $this->updated_at,
        ];
    }
}
