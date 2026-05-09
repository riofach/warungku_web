<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionItem extends Model
{
    use HasUuids;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'transaction_id',
        'item_id',
        'item_unit_id',
        'buy_price',
        'price',
        'quantity',
        'quantity_base_used',
        'subtotal',
    ];

    protected $casts = [
        'buy_price' => 'integer',
        'price' => 'integer',
        'quantity' => 'integer',
        'quantity_base_used' => 'integer',
        'subtotal' => 'integer',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ItemUnit::class, 'item_unit_id');
    }
}
