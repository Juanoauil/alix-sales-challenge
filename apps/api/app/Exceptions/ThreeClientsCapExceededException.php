<?php

namespace App\Exceptions;

use App\Models\Product;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Thrown by SaleService when a product has already been sold to 3 distinct clients today
 * and the current client is not one of them.
 * Implements Responsable so Laravel renders it as 422 JSON automatically.
 *
 * Error matrix: Rule (b) → 422 with field-targeted message under errors.items.
 */
class ThreeClientsCapExceededException extends RuntimeException implements Responsable
{
    public function __construct(
        public readonly Product $product
    ) {
        parent::__construct(
            "Product {$this->product->name} already sold to 3 distinct clients today"
        );
    }

    public function toResponse($request): JsonResponse
    {
        $message = "Product {$this->product->name} already sold to 3 distinct clients today";

        return response()->json([
            'message' => $message,
            'errors'  => [
                'items' => [$message],
            ],
        ], 422);
    }
}
