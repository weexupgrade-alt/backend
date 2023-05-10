<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class Reservation extends Model implements Auditable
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
        $query = Reservation::with('reservable')->where('location', $location)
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
        $entryModelName = $entryId[0] == 'B' ? 'App\BulkWarehouseEntry' : 'App\WarehouseEntry';

        return (new $entryModelName())::where('entryId', $entryId)->first();
    }
}
