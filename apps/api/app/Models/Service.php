<?php

namespace App\Models;

use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'description',
        'price',
        'required_product_id',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'required_product_id' => 'integer',
            'deleted_at' => 'datetime',
        ];
    }

    /**
     * The Product this service requires. Mandatory — a service can only be sold
     * while its product has stock. Eager-loading may still return null when the
     * Product is soft-deleted (Eloquent default scope excludes trashed records).
     */
    public function requiredProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'required_product_id');
    }

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }
}
