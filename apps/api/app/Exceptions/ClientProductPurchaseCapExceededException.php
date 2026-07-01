<?php

namespace App\Exceptions;

use App\Models\Product;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Thrown by SaleService when the same client has already purchased the same product
 * (directly or through a service that requires it) 3 times on the same day.
 * Implements Responsable so Laravel renders it as 422 JSON automatically.
 *
 * Error matrix: same shape as InsufficientStockException — 422 with field-targeted
 * message under errors.items so the frontend can surface it inline.
 */
class ClientProductPurchaseCapExceededException extends RuntimeException implements Responsable
{
    public function __construct(
        public readonly Product $product
    ) {
        parent::__construct(
            "This client already purchased {$this->product->name} 3 times today — daily limit reached."
        );
    }

    public function toResponse($request): JsonResponse
    {
        $message = "This client already purchased {$this->product->name} 3 times today — daily limit reached.";

        return response()->json([
            'message' => $message,
            'errors'  => [
                'items' => [$message],
            ],
        ], 422);
    }
}
