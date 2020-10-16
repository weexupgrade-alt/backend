<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;
use Carbon\Carbon;
use App\Traits\HasStateTable;
use App\Services\Charge\IChargeable;
use App\Services\Inventory\AssignWarehouse;
use LogicException;
use DB;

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
        return $this->hasManyThrough(BulkWarehouseEntryBoxItem::class, BulkWarehouseEntryBox::class, 'entry_id', 'box_id');
    }

    public function splitApartItemsToBoxes($arrivedCount, $isTruck)
    {
        $planTotalItemsCount = 0;
        $itemCollect = [];

        foreach ($this->items as $item) {
            if (!isset($itemCollect[$item->commodity_id])) {
                $itemCollect[$item->commodity_id] = 0;
            }
            $itemCollect[$item->commodity_id] += $item->count;
            $planTotalItemsCount += $item->count;
        }

        $arrivedItemsCountPerBox = ceil($planTotalItemsCount / $arrivedCount);
        $tempBoxCollect = [];
        $boxId = 0;

        foreach ($itemCollect as $commodityId => $itemTotalCount) {
            $itemsLeftCount = $itemTotalCount;
            \Log::info("itemsLeftCount: $itemsLeftCount, arrivedItemsCountPerBox: $arrivedItemsCountPerBox");

            while ($itemsLeftCount > 0) {
                if (!isset($tempBoxCollect[$boxId])) {
                    $tempBoxCollect[$boxId] = [$commodityId => 0];
                }
                // 构造出来被装填的箱子剩余可用空间
                $boxSpaceLeft = $arrivedItemsCountPerBox - collect($tempBoxCollect[$boxId])->sum();
                \Log::info("commodityId: $commodityId, itemsLeftCount: $itemsLeftCount, boxSpaceLeft: $boxSpaceLeft");

                if ($itemsLeftCount >= $boxSpaceLeft) {
                    // 还未分配的可用货物数 大于等于 箱子剩余可用空间，则将该箱子装满，箱子ID自增
                    $itemsLeftCount -= $boxSpaceLeft;
                    $tempBoxCollect[$boxId][$commodityId] = $boxSpaceLeft;
                    \Log::info("boxId: $boxId, " . json_encode($tempBoxCollect[$boxId]));
                    ++$boxId;
                } else {
                    // 还未分配的可用货物数 小于 箱子剩余可用空间，则将剩余货物全部放入该箱
                    $tempBoxCollect[$boxId][$commodityId] = $itemsLeftCount;
                    $itemsLeftCount = 0;
                }
            }
        }

        $warehouseBoxCollect = [];

        foreach ($tempBoxCollect as $box) {
            $warehouseBoxCollect[] = $this->convertToBulkWarehouseBox($box, $isTruck);
        }

        return $warehouseBoxCollect;
    }

    private function convertToBulkWarehouseBox($boxCollectItem, $isTruck)
    {
        $barcodes = [];
        foreach ($boxCollectItem as $commodityId => $count) {
            $barcodes[] = [
                'barcode' => BulkCommodity::find($commodityId)->barCode,
                'count' => $count
            ];
        }

        if (!$barcodes) {
            throw new LogicException(__("exceptions.barcode-required"));
        }

        $box = BulkWarehouseBox::putAwayBuild(
            $barcodes,
            $this->warehouse_id,
            BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
            null,
            $isTruck
        );
        $box->setMeta('entryId', $this->entryId);
        return $box;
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
