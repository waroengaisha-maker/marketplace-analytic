<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportImportOperation extends Model
{
    protected $fillable = [
        'user_id',
        'status',
        'orders',
        'income',
        'order_path',
        'income_path',
        'error_message',
        'order_date_from', 'order_date_to', 'income_date_from', 'income_date_to',
        'current_file', 'current_phase',
    ];

    protected $casts = [
        'orders' => 'integer',
        'income' => 'integer',
        'order_date_from' => 'date:Y-m-d', 'order_date_to' => 'date:Y-m-d',
        'income_date_from' => 'date:Y-m-d', 'income_date_to' => 'date:Y-m-d',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
