<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockDisputeNote extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'stock_dispute_id',
        'user_id',
        'note',
    ];

    public function dispute(): BelongsTo
    {
        return $this->belongsTo(StockDispute::class, 'stock_dispute_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
