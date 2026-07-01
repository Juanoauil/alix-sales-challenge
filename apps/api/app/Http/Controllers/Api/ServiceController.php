<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreServiceRequest;
use App\Http\Requests\UpdateServiceRequest;
use App\Http\Resources\ServiceResource;
use App\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ServiceController extends Controller
{
    /**
     * Display a paginated listing of services.
     * ADR-B9: eager-loads requiredProduct to prevent N+1 on the AG Grid product-name column.
     * ADR-B8: paginate defaults to 15; frontend can override via ?per_page= (capped at 200).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min($request->integer('per_page', 15), 200);

        return ServiceResource::collection(
            Service::with('requiredProduct')->paginate($perPage)
        );
    }

    /**
     * Store a newly created service.
     * Returns 201 with the created resource (bare JSON — ADR-B7).
     * After create the requiredProduct relation is loaded so ServiceResource renders it.
     */
    public function store(StoreServiceRequest $request): JsonResponse
    {
        $service = Service::create($request->validated());
        $service->load('requiredProduct');

        return (new ServiceResource($service))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display the specified service.
     * Eager-loads requiredProduct for the single-resource shape.
     */
    public function show(Service $service): ServiceResource
    {
        $service->load('requiredProduct');

        return new ServiceResource($service);
    }

    /**
     * Update the specified service (PATCH semantics — ADR-B3).
     */
    public function update(UpdateServiceRequest $request, Service $service): ServiceResource
    {
        $service->update($request->validated());
        $service->load('requiredProduct');

        return new ServiceResource($service);
    }

    /**
     * Soft-delete the specified service (ADR-B4).
     * Returns 204 No Content.
     */
    public function destroy(Service $service): Response
    {
        $service->delete();

        return response()->noContent();
    }
}
