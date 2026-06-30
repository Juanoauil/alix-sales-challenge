<?php

namespace App\Providers;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * ADR-B7: Disable the default { "data": ... } envelope from JsonResource.
     * Paginated index responses still return { data, meta, links } from Laravel's
     * paginator — that envelope is independent of the JsonResource wrapper.
     * Single-resource responses (show, store, update) return bare JSON objects.
     */
    public function boot(): void
    {
        JsonResource::withoutWrapping();
    }
}
