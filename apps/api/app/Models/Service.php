<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Service extends Model
{
    /** @use HasFactory<\Database\Factories\ServiceFactory> */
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
        'required_product_id',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price'               => 'decimal:2',
            'required_product_id' => 'integer',
            'deleted_at'          => 'datetime',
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

    /**
     * Sale items referencing this service.
     */
    public function saleItems(): HasMany
    {
        return $this->hasMany(\App\Models\SaleItem::class);
    }
}
