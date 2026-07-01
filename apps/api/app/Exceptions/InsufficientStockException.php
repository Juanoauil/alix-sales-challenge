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
        parent::__construct($this->buildMessage());
    }

    public function toResponse($request): JsonResponse
    {
        $message = $this->buildMessage();

        return response()->json([
            'message' => $message,
            'errors'  => [
                'items' => [$message],
            ],
        ], 422);
    }

    /**
     * Two variants: fully out of stock vs. partial availability.
     * Both mention that the product list has moved on, since the frontend
     * refreshes on 422.items and the user may be confused by the change.
     */
    private function buildMessage(): string
    {
        if ($this->product->stock === 0) {
            return "{$this->product->name} is out of stock. The product list was refreshed — please pick another item.";
        }

        return "Only {$this->product->stock} unit(s) of {$this->product->name} left in stock, but {$this->demand} were requested. Please reduce the quantity.";
    }
}
