<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    /** @use HasFactory<\Database\Factories\ProductFactory> */
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'description',
        'price',
        'stock',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price'      => 'decimal:2',
            'stock'      => 'integer',
            'deleted_at' => 'datetime',
        ];
    }

    /**
     * Services that depend on this product (FK: services.required_product_id).
     */
    public function dependentServices(): HasMany
    {
        return $this->hasMany(Service::class, 'required_product_id');
    }

    /**
     * Sale items referencing this product.
     */
    public function saleItems(): HasMany
    {
        return $this->hasMany(\App\Models\SaleItem::class);
    }
}
