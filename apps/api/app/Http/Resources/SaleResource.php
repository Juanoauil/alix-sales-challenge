<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * SaleResource — formats a single sale (with optional relations).
 *
 * ADR-8: client resolved via withTrashed(); deleted_at is exposed so the frontend
 * can show an "(archived)" marker if desired.
 * ADR-9: no edit or delete fields.
 */
class SaleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'client_id'      => $this->client_id,
            'client'         => $this->whenLoaded('client', fn () => $this->client
                ? [
                    'id'         => $this->client->id,
                    'name'       => $this->client->name,
                    'email'      => $this->client->email,
                    'deleted_at' => $this->client->deleted_at,
                ]
                : null
            , null),
            'sale_date'      => $this->sale_date,
            'daily_sequence' => $this->daily_sequence,
            'total'          => $this->total,
            'items'          => SaleItemResource::collection($this->whenLoaded('items')),
            'created_at'     => $this->created_at,
            'updated_at'     => $this->updated_at,
        ];
    }
}
