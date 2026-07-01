<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreClientRequest;
use App\Http\Requests\UpdateClientRequest;
use App\Http\Resources\ClientResource;
use App\Models\Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ClientController extends Controller
{
    /**
     * Display a paginated listing of clients.
     * ADR-B8: paginate defaults to 15; frontend can override via ?per_page= (capped at 200).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min($request->integer('per_page', 15), 200);

        return ClientResource::collection(Client::paginate($perPage));
    }

    /**
     * Store a newly created client.
     * Returns 201 with the created resource (bare JSON — ADR-B7).
     */
    public function store(StoreClientRequest $request): JsonResponse
    {
        $client = Client::create($request->validated());

        return (new ClientResource($client))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display the specified client.
     */
    public function show(Client $client): ClientResource
    {
        return new ClientResource($client);
    }

    /**
     * Update the specified client (PATCH semantics — ADR-B3).
     */
    public function update(UpdateClientRequest $request, Client $client): ClientResource
    {
        $client->update($request->validated());

        return new ClientResource($client);
    }

    /**
     * Soft-delete the specified client (ADR-B4).
     * Returns 204 No Content.
     */
    public function destroy(Client $client): Response
    {
        $client->delete();

        return response()->noContent();
    }
}
