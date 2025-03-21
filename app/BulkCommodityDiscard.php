<?php

namespace App;

use App\Exceptions\LogicException;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Services\Inventory\WarehouseManager;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\BulkCommodityDiscard
 *
 * @deprecated 已作废，bulk_commodity_discards表已删除
 * @property int $count
 * @property int $state
 * @property int $user_id
 * @property int $warehouse_id
 * @property int $commodity_id
 * @property Commodity $commodity
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|WarehouseStorageCommodityBacklog[] $backlogs
 * @property-read int|null $backlogs_count
 * @property-read mixed $show_state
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

        $count = $this->count;
        $warehouseId = $this->warehouse_id;
        $commodity = $this->commodity;
        $warehouseMountedCount = $commodity->availableCount($warehouseId);
        Helper::writeLog('debug', 'DISCARD start: comId=' . $commodity->id . '| count=' . $count . '| wId=' . $warehouseId . '| warehouseMountedCount=' . $warehouseMountedCount);
        if ($count > $warehouseMountedCount) {
            throw new LogicException('商品库存不足(只能从非转运储位,且未锁定部分弃置)');
        }

        DB::transaction(function () use ($commodity, $warehouseId, $count, $warehouseMountedCount) {
            $commodity->transferCount = $count;
            $deduceCount = 0;

            // 可扣减的库存
            $totalCount = 0;
            $items = WarehouseStorage::getOrderedContainers($commodity->id, $warehouseId, false);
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

                $lock = Commodity::banByConcurrency($this->commodity_id, $this->warehouse_id, 'finish-bulk-commodity-discard');

                // 一个下架方案生成一个弃置记录
                foreach ($this->backlogs as $backLog) {
                    BulkCommodityDiscardRecord::create([
                        'entry_id' => BulkCommodityDiscardRecord::createEntryId(
                            $this->user_id
                        ),
                        'user_id' => $this->user_id,
                        'barCode' => $this->commodity->barCode,
                        'warehouse_id' => $warehouseId,
                        'container_id' => $backLog->batch->container->id,
                        'container' => $backLog->batch->container->container_id,
                        'tracking' => $backLog->batch->box->tracking_no,
                        'number' => $backLog->count,
                    ]);
                }

                $inventoryManager = new WarehouseManager();
                $inventoryManager->outbound(
                    $commodity->id,
                    $warehouseId,
                    $deduceCount,
                    InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD,
                    $this->id,
                    WarehouseStorageCommodityBacklog::SOURCE_BULK_COMMODITY_DISCARD,
                    "弃置订单：{$this->id}",
                    ["discard_id" => $this->id]
                );
                Commodity::releaseLock($lock, $this->commodity_id, 'finish-bulk-commodity-discard');
            }
            Helper::writeLog('bulk-commodity-discard', sprintf("count: %d,  deduceCount: %d, warehouseMountedCount: %d", $count, $deduceCount, $warehouseMountedCount));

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
        return $this->belongsTo(Commodity::class)->withTrashed();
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

    /**
     * 确认弃置订单
     */
    public function confirm()
    {
        Helper::writeLog('bulk-commodity-discard', 'into confirm');
        Helper::writeLog('bulk-commodity-discard', $this);

        DB::transaction(function () {
            $this->state = BulkCommodityDiscard::STATE_CONFIRM;
            $this->save();

            // 判断能否下架对应库存数
            $this->checkAvailableCount();
            Helper::writeLog('bulk-commodity-discard', 'sufficiency');

            SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);
            $lock = Commodity::banByConcurrency($this->commodity_id, $this->warehouse_id, 'bulk-commodity-discard-confirm');

            // 生成下架方案，
            WarehouseStorageCommodityBacklog::generate(
                $this->commodity_id,
                $this->warehouse_id,
                $this->count,
                $this->id,
                WarehouseStorageCommodityBacklog::SOURCE_BULK_COMMODITY_DISCARD
            );
            Commodity::releaseLock($lock, $this->commodity_id, 'bulk-commodity-discard-confirm');
        });
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function backlogs()
    {
        return $this->hasMany(WarehouseStorageCommodityBacklog::class, 'source_id', 'id')
            ->where('source', WarehouseStorageCommodityBacklog::SOURCE_BULK_COMMODITY_DISCARD)
            ->whereColumn('commodity_id', 'commodity_id')
            ->where('status', WarehouseStorageCommodityBacklog::STATUS_DRAFT);
    }

    /**
     * 废除弃置订单
     */
    public function cancel()
    {
        Helper::writeLog('bulk-commodity-discard', 'into cancel');
        Helper::writeLog('bulk-commodity-discard', $this);

        DB::transaction(function () {
            $this->state = BulkCommodityDiscard::STATE_DELETED;
            $this->save();

            // 存在下架方案则删除下架方案
            if ($this->backlogs->count() > 0) {
                WarehouseStorageCommodityBacklog::cancelByCondition([
                    'commodity_id' => $this->commodity->id,
                    'warehouse_id' => $this->warehouse_id,
                    'source_id' => $this->id,
                    'source' => WarehouseStorageCommodityBacklog::SOURCE_BULK_COMMODITY_DISCARD
                ]);
            }
            $this->delete();
        });
    }
}
