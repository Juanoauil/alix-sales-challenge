<?php

namespace App\Providers;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    /**
     * ADR-B7: disable the default { "data": ... } JsonResource envelope.
     * Paginated responses keep { data, meta, links } from Laravel's paginator.
     * Single-resource responses (show, store, update) return bare JSON.
     */
    public function boot(): void
    {
        JsonResource::withoutWrapping();
    }
}
