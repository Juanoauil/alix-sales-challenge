<?php

namespace App\Exceptions;

use App\Models\Service;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Thrown by SaleService when a service requires a product that has been hard-deleted
 * (product_id is null after ON DELETE SET NULL) and thus cannot have its stock checked.
 * Implements Responsable so Laravel renders it as 422 JSON automatically.
 *
 * Error matrix: service required product missing → 422 under errors.items.
 */
class ServiceRequiredProductMissingException extends RuntimeException implements Responsable
{
    public function __construct(
        public readonly Service $service
    ) {
        parent::__construct(
            "Service requires a product that is no longer available"
        );
    }

    public function toResponse($request): JsonResponse
    {
        return response()->json([
            'message' => 'Service requires a product that is no longer available',
            'errors'  => [
                'items' => ['Service requires a product that is no longer available'],
            ],
        ], 422);
    }
}
