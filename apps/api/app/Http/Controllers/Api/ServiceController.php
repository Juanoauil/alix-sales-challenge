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
    /** ADR-B8: per_page default 15, cap 200. ADR-B9: eager-loads requiredProduct to prevent N+1. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min($request->integer('per_page', 15), 200);

        return ServiceResource::collection(
            Service::with('requiredProduct')->paginate($perPage)
        );
    }

    /** ADR-B7: bare JSON response, 201. Loads requiredProduct so ServiceResource renders it. */
    public function store(StoreServiceRequest $request): JsonResponse
    {
        $service = Service::create($request->validated());
        $service->load('requiredProduct');

        return (new ServiceResource($service))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Service $service): ServiceResource
    {
        $service->load('requiredProduct');

        return new ServiceResource($service);
    }

    /** ADR-B3: PATCH semantics. */
    public function update(UpdateServiceRequest $request, Service $service): ServiceResource
    {
        $service->update($request->validated());
        $service->load('requiredProduct');

        return new ServiceResource($service);
    }

    /** ADR-B4: soft-delete, 204. */
    public function destroy(Service $service): Response
    {
        $service->delete();

        return response()->noContent();
    }
}
