<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use App\Traits\StateMachine;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\BatchOutboundOrder
 *
 * @property int $id
 * @property string|null $deleted_at
 * @property string $state
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\OutboundOrder[] $orders
 * @property-read int|null $orders_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 * @method static bool|null forceDelete()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BatchOutboundOrder newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BatchOutboundOrder newQuery()
 * @method static \Illuminate\Database\Query\Builder|\App\BatchOutboundOrder onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BatchOutboundOrder query()
 * @method static bool|null restore()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BatchOutboundOrder whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BatchOutboundOrder whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BatchOutboundOrder whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BatchOutboundOrder whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BatchOutboundOrder whereUpdatedAt($value)
 * @method static \Illuminate\Database\Query\Builder|\App\BatchOutboundOrder withTrashed()
 * @method static \Illuminate\Database\Query\Builder|\App\BatchOutboundOrder withoutTrashed()
 * @mixin \Eloquent
 */
class BatchOutboundOrder extends Model implements Auditable
{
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
                        // 从未进入已分拣状态的订单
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
        return $this->hasMany(OutboundOrder::class, 'batch_id');
    }
}
