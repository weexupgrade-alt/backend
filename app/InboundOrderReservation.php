<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\InboundOrderReservation
 *
 * @property int $id
 * @property int $warehouse_id
 * @property string $location 位置
 * @property string|null $note
 * @property string $entryId 预约小包大宗entryId
 * @property string $start_at 预约开始时间
 * @property string $end_at 预约结束时间
 * @property bool $is_bulk
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int $reservable_id
 * @property string $reservable_type
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read Model|\Eloquent $reservable
 */
class InboundOrderReservation extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = ['warehouse_id', 'location', 'note', 'entryId', 'start_at', 'end_at', 'is_bulk'];

    public function reservable()
    {
        return $this->morphTo();
    }

    public static $rules = [
        'warehouse_id' => 'required|numeric',
        'location' => 'required',
        'entryId' => 'required',
        'start_at' => 'required',
        'end_at' => 'required'
    ];

    public static function checkTimeRange($warehouseId, $location, $start, $end, $excludeId = null)
    {
        $query = InboundOrderReservation::with('reservable')->where('location', $location)
            ->where('warehouse_id', $warehouseId)
            ->where(function ($query) use ($start, $end) {
                $query->whereBetween('start_at', [$start, $end])
                    ->orWhereBetween('end_at', [$start, $end])
                    ->orWhere(function ($q) use ($start, $end) {
                        $q->where('start_at', '<=', $start)
                        ->where('end_at', '>=', $end);
                    });
            });

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        $reservation_exist = $query->first();

        return !!$reservation_exist;
    }

    public static function checkEntryIdValid($entryId)
    {
        return InboundOrder::query()->where('entryId', $entryId)->first();
    }
}
