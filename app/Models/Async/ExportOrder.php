<?php

namespace App\Models\Async;

use Illuminate\Database\Eloquent\Model;

class ExportOrder extends Model
{
    public $timestamps = false;

    protected $table = 'export_orders';

    protected $fillable = [
        'task_id',
        'order_ids',
    ];

    protected $casts = [
        'order_ids' => 'array',
    ];
}
