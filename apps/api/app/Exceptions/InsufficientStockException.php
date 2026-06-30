<?php

namespace App\Exceptions;

use App\Models\Product;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;

/**
 * Thrown by SaleService when a product's stock is insufficient for the requested quantity.
 * Implements Responsable so Laravel renders it as 422 JSON automatically.
 *
 * Error matrix: Rule (c) → 422 with field-targeted message under errors.items.
 */
class InsufficientStockException extends RuntimeException implements Responsable
{
    public function __construct(
        public readonly Product $product,
        public readonly int $demand
    ) {
        parent::__construct(
            "Insufficient stock for {$this->product->name} (have {$this->product->stock}, need {$this->demand})"
        );
    }

    public function toResponse($request): JsonResponse
    {
        $message = "Insufficient stock for {$this->product->name} (have {$this->product->stock}, need {$this->demand})";

        return response()->json([
            'message' => $message,
            'errors'  => [
                'items' => [$message],
            ],
        ], 422);
    }
}
