<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use App\Traits\StateMachine;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use DB;

class BatchOutboundOrder extends Model implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    public $cacheFor = 3600 * 24 * 1;
    protected static $flushCacheOnUpdate = true;

    use \OwenIt\Auditing\Auditable;
    use StateMachine;
    use SoftDeletes;

    const STATE_SORTING = 'sorting';
    const STATE_SORTED = 'sorted';

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $states = [static::STATE_SORTING, static::STATE_SORTED];

        $defaultState = static::STATE_SORTING;

        $events = [
            [
                'name' => 'finish_sort',
                'from' => static::STATE_SORTING,
                'to' => static::STATE_SORTED,
                'before' => function () {
                    $this->orders->each(function ($order) {
                        if (!$order->hasSorted()) {
                            $order->runEvent('finish_sort');
                        }
                    });
                },
            ],
        ];

        $this->createMachine($states, $defaultState, $events);
    }

    public function orders()
    {
        return $this->hasMany(OutboundOrder::class, 'batch_id')->withTrashed();
    }
}
