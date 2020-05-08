<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;
use Carbon\Carbon;
use App\Traits\HasStateTable;
use App\Services\Charge\IChargeable;
use App\Services\Inventory\AssignWarehouse;

/**
 * App\BulkWarehouseEntry
 *
 * @property int $id
 * @property string $entryId
 * @property string|null $trackingNumber
 * @property bool $selfDelivery
 * @property float $weight
 * @property string|null $delivery
 * @property string|null $state
 * @property string|null $sender
 * @property string|null $address
 * @property string|null $zipCode
 * @property string|null $contact
 * @property string|null $remark
 * @property string|null $questionRemark
 * @property-read int|null $boxes_count
 * @property string|null $deleted_at
 * @property int $user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int $count_status
 * @property array|null $state_table
 * @property int $warehouse_id
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkWarehouseEntryBox[] $boxes
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read mixed $total_items_count
 * @property-read mixed $total_items_real_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkWarehouseEntryBoxItem[] $items
 * @property-read int|null $items_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\OutboundOrder[] $orders
 * @property-read int|null $orders_count
 * @property-read \App\User $user
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereAddress($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereBoxesCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereContact($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereCountStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereDelivery($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereEntryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereQuestionRemark($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereRemark($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereSelfDelivery($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereSender($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereStateTable($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereTrackingNumber($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereWarehouseId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereWeight($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntry whereZipCode($value)
 * @mixin \Eloquent
 */
class BulkWarehouseEntry extends WarehouseEntry implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasStateTable, AssignWarehouse;

    private $chargeManager = null;

    protected $casts = [
        'state_table' => 'array',
    ];

    public static function orderIdPrefix()
    {
        return 'BA';
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    public function boxes()
    {
        return $this->hasMany(BulkWarehouseEntryBox::class, 'entry_id');
    }

    public function items()
    {
        return $this->hasManyThrough(
            BulkWarehouseEntryBoxItem::class,
            BulkWarehouseEntryBox::class,
            'entry_id',
            'box_id'
        );
    }

    public function saveStateTable()
    {
        $this->state_table = array_merge($this->state_table, [
            $this->state => Carbon::now(),
        ]);
        $this->save();
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new Services\Charge\Manager\BulkWarehouseEntryManager(
                $this
            );
        }
        return $this->chargeManager;
    }

    // IChargeable implements
    public function getOrderId()
    {
        return $this->entryId;
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            "admin.bulk-warehouse-entries.full-access",
            $currentWarehouse
        );
    }
}
