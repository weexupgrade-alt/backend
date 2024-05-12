<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use App\BulkCommodityDiscardRecord;
use Illuminate\Support\Facades\DB;
use App\BulkCommodity;
use App\Exceptions\LogicException;
use App\MessageHelper;
use App\Services\Inventory\Manager\BulkDiscardManager;
use App\Warehouse;

/**
 * @property int $count
 */
class BulkCommodityDiscard extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $guarded = [];

    public const STATE_DRAFT = 0;
    public const STATE_CONFIRM = 1;
    public const STATE_FINISHED = 2;
    public const STATE_DELETED = 3;

    public static function getFilters()
    {
        return [
            self::warehouseFilter(),
            [
                'type' => 'text',
                'label' => '客户ID',
                'placeholder' => '客户ID',
                'name' => 'userId',
            ],
            [
                'type' => 'tag',
                'label' => 'SKU/条码',
                'placeholder' => 'SKU/条码',
                'name' => 'multiSkuOrBarCode',
            ],
            [
                'type' => 'select',
                'label' => '订单状态',
                'placeholder' => '订单状态',
                'name' => 'state',
                'options' => 'enums.discard-commodity.state',
            ],
        ];
    }

    protected $appends = ['show_state'];

    public function finish($adminUserId)
    {
        if ($this->state != self::STATE_CONFIRM) {
            throw new LogicException('当前订单状态无法确认完成');
        }

        $discardId = $this->id;
        $count = $this->count;
        $warehouseId = $this->warehouse_id;
        $commodity = $this->commodity;
        $warehouseMountedCount = $commodity->availableCount($warehouseId);
        Helper::writeLog('debug', 'DISCARD start: comId=' . $commodity->id . '| count=' . $count . '| wId=' . $warehouseId . '| warehouseMountedCount=' . $warehouseMountedCount);
        if ($count > $warehouseMountedCount) {
            throw new LogicException('商品库存不足(只能从非转运储位,且未锁定部分弃置)');
        }

        DB::transaction(function () use ($commodity, $warehouseId, $count, $warehouseMountedCount, $discardId) {
            $commodity->transferCount = $count;
            $deduceCount = 0;

            // 可扣减的库存
            $totalCount = 0;
            $items = BulkWarehouseStorage::getOrderedContainers($commodity->id, $warehouseId, false);
            foreach ($items as $item) {
                $totalCount += $item->mounted_count;
            }

            if ($count > $totalCount) {
                throw new LogicException("商品实际库存不足");
            }

            if ($warehouseMountedCount > 0) {
                $deduceCount = $count;
                if ($deduceCount > $warehouseMountedCount) {
                    $deduceCount = $warehouseMountedCount;
                }

                $bulkWarehouseBox = BulkWarehouseBox::outboundBuild(
                    ['commodity' => $commodity, 'count' => $deduceCount],
                    $warehouseId,
                    BulkWarehouseStorage::SOURCE_BULK_COMMODITY_DISCARD
                );
                $bulkWarehouseBox->setMeta('commodity', $commodity);

                $inventoryManager = new BulkDiscardManager($bulkWarehouseBox);
                $logMeta = [
                    'discard_id' => $discardId,
                ];
                $inventoryManager->setMeta($logMeta);
                $inventoryManager->doInventory();
            }

            Helper::writeLog('debug', 'DISCARD ' . sprintf("count: %d, deduceCount: %d, warehouseMountedCount: %d", $count, $deduceCount, $warehouseMountedCount));

            $commodity->currency = Warehouse::getCurrencyForWarehouseId($warehouseId);
            $chargeManager = $commodity->getChargeManager();
            $chargeManager->setMeta(['warehouse_id' => $warehouseId]);
            $chargeManager->doCharge();
        });
        $this->state = self::STATE_FINISHED;
        $this->save();
        MessageHelper::notifyUserDiscardRequest($adminUserId, $commodity->barCode, $count, $warehouseId);
    }
    public function checkAvailableCount()
    {
        $warehouseMountedCount = $this->commodity->availableCount($this->warehouse_id);
        if ($this->count > $warehouseMountedCount) {
            throw new LogicException('商品库存不足(只能从非转运储位,且未锁定部分弃置)');
        }
    }
    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class)->withTrashed();
    }

    /**
     * 已删除的记录修改状态为 deleted
     */
    public function getShowStateAttribute()
    {
        $map = [
            self::STATE_DRAFT => 'draft',
            self::STATE_CONFIRM => 'confirmed',
            self::STATE_DELETED => 'deleted',
            self::STATE_FINISHED => 'finished',
        ];
        if ($this->trashed()) {
            return $map[self::STATE_DELETED];
        }
        return $map[$this->state];
    }
}
