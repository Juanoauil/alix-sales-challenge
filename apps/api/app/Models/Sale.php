<?php

namespace App\Models;

use Database\Factories\SaleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    /** @use HasFactory<SaleFactory> */
    use HasFactory;

    // ADR-9: NO SoftDeletes — sales are append-only financial records.

    protected $fillable = [
        'client_id',
        'sale_date',
        'daily_sequence',
        'total',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'daily_sequence' => 'integer',
        ];
    }

    /**
     * The client who made this sale (ADR-8: use withTrashed() in queries).
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }
}
