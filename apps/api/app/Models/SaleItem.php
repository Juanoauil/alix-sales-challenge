<?php

namespace App\Models;

use Database\Factories\SaleItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleItem extends Model
{
    /** @use HasFactory<SaleItemFactory> */
    use HasFactory;

    // ADR-9: NO SoftDeletes — items live and die with their parent sale (CASCADE).

    // ADR-5: item_name + unit_price + subtotal are snapshot columns, frozen at sale-creation time.
    protected $fillable = [
        'sale_id',
        'product_id',
        'service_id',
        'item_name',
        'quantity',
        'unit_price',
        'subtotal',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'quantity' => 'integer',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * The product referenced by this line item (ADR-8: use withTrashed() in queries).
     * Nullable because service lines have product_id = null.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * The service referenced by this line item (ADR-8: use withTrashed() in queries).
     * Nullable because product lines have service_id = null.
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
