<?php

namespace App;

use App\Exceptions\LogicException;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Services\Business\Inventory\WarehouseManager;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\CommodityDiscard
 *
 * @property int $id
 * @property int $user_id
 * @property int $state
 * @property int $count
 * @property \App\Commodity $commodity
 * @property int $commodity_id 商品id
 * @property int $warehouse_id 仓库ID
 * @property string $remark 备注
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|WarehouseStorageCommodityBacklog[] $backlogs
 * @property-read int|null $backlogs_count
 * @property-read mixed $actions
 * @property-read mixed $show_state
 */
class CommodityDiscard extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;
    use HasSnowflakePrimary;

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
                'label' => Helper::trans('commodity-discard.get-filters.customer-id'),
                'placeholder' => Helper::trans('commodity-discard.get-filters.customer-id'),
                'name' => 'userId',
            ],
            [
                'type' => 'tag',
                'label' => Helper::trans('commodity-discard.get-filters.sku-barcode'),
                'placeholder' => Helper::trans('commodity-discard.get-filters.sku-barcode'),
                'name' => 'multiSkuOrBarCode',
            ],
            [
                'type' => 'select',
                'label' => Helper::trans('commodity-discard.get-filters.order-state'),
                'placeholder' => Helper::trans('commodity-discard.get-filters.order-state'),
                'name' => 'state',
                'options' => 'enums.discard-commodity.state',
            ],
        ];
    }

    protected $appends = [
        'show_state',
        'actions',
    ];

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // 订单号, 请求批次uuid,操作人名称，操作人角色名
        return [
            $this->user_id . '-' . $this->id,
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    public function getActionsAttribute()
    {
        // edit 修改
        // confirm 确认订单
        // delete 作废
        // finish 完成弃置

        if (starts_with(\Route::currentRouteName(), 'admin')) {
            return $this->getAdminActions();
        } else {
            return $this->getUserActions();
        }
    }

    public function getAdminActions()
    {
        $actions = [];

        if ($this->state == static::STATE_DRAFT) {
            $actions = array_merge($actions, ['delete']);
        }

        if ($this->state == static::STATE_CONFIRM) {
            $actions = array_merge($actions, ['finish','delete']);
        }
        return $actions;
    }

    public function getUserActions()
    {
        $actions = [];

        if ($this->state == static::STATE_DRAFT) {
            $actions = array_merge($actions, ['edit','confirm', 'delete']);
        }

        return $actions;
    }


    public function finish($adminUserId)
    {
        Helper::writeLog('commodity-discard', 'into finish');
        Helper::writeLog('commodity-discard', $this);

        if ($this->state != self::STATE_CONFIRM) {
            throw new LogicException(Helper::trans('commodity-discard.finish.state-not-confirm'));
        }

        $count = $this->count;
        $warehouseId = $this->warehouse_id;
        $commodity = $this->commodity;

        // 判断能否下架对应库存数
        $warehouseMountedCount = $commodity->totalCountByWarehouse($warehouseId);
        Helper::writeLog('commodity-discard', 'start: comId=' . $commodity->id . '| count=' . $count . '| wId=' . $warehouseId . '| warehouseMountedCount=' . $warehouseMountedCount);
        if ($count > $warehouseMountedCount) {
            throw new LogicException(Helper::trans('commodity-discard.finish.insufficient-stock'));
        }

        DB::transaction(function () use ($commodity, $warehouseId, $count, $warehouseMountedCount) {
            $commodity->transferCount = $count;

            if ($warehouseMountedCount > 0) {
                // 弃置
                $lock = Commodity::banByConcurrency($this->commodity_id, $this->warehouse_id, 'finish-commodity-discard');

                // 一个下架方案生成一个弃置记录
                foreach ($this->backlogs as $backLog) {
                    CommodityDiscardRecord::create([
                        'entry_id' => CommodityDiscardRecord::createEntryId(
                            $commodity->user_id
                        ),
                        'user_id' => $commodity->user_id,
                        'barCode' => $commodity->barCode,
                        'warehouse_id' => $warehouseId,
                        'container_id' => $backLog->batch->container->id,
                        'container' => $backLog->batch->container->storage_area . '-' . $backLog->batch->container->container_id,
                        'tracking' => $backLog->batch->box->tracking_no,
                        'number' => $backLog->count,
                    ]);
                }

                $manager = new WarehouseManager();
                $manager->outbound(
                    $this->commodity_id,
                    $this->warehouse_id,
                    $this->count,
                    InventoryLog::CHANGE_METHOD_COMMODITY_DISCARD,
                    $this->id,
                    WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD,
                    "弃置订单：{$this->id}",
                    ["discard_id" => $this->id]
                );
                Commodity::releaseLock($lock, $this->commodity_id, 'finish-commodity-discard');
            }
            Helper::writeLog('commodity-discard', sprintf("count: %d", $count));

            $commodity->currency = Warehouse::getCurrencyForWarehouseId($warehouseId);
            $chargeManager = $commodity->getChargeManager();
            $chargeManager->setMeta(['warehouse_id' => $warehouseId]);
            $chargeManager->doCharge();
        });
        $this->state = self::STATE_FINISHED;
        $this->save();
        MessageHelper::notifyUserCommodityDiscardRequest($adminUserId, $commodity->barCode, $count, $warehouseId);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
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
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function backlogs()
    {
        return $this->hasMany(WarehouseStorageCommodityBacklog::class, 'source_id', 'id')
            ->where('source', WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD)
            ->whereColumn('commodity_id', 'commodity_id')
            ->where('status', WarehouseStorageCommodityBacklog::STATUS_DRAFT);
    }

    /**
     * 确认弃置订单
     */
    public function confirm()
    {
        Helper::writeLog('commodity-discard', 'into confirm');
        Helper::writeLog('commodity-discard', $this);

        DB::transaction(function () {
            $this->state = CommodityDiscard::STATE_CONFIRM;
            $this->save();

            // 判断能否下架对应库存数
            $this->commodity->canDeduceCount($this->count, $this->warehouse_id);
            Helper::writeLog('commodity-discard', 'sufficiency');

            SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);
            $lock = Commodity::banByConcurrency($this->commodity_id, $this->warehouse_id, 'commodity-discard-confirm');

            // 生成下架方案，
            WarehouseStorageCommodityBacklog::generate(
                $this->commodity_id,
                $this->warehouse_id,
                $this->count,
                $this->id,
                WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD
            );
            Commodity::releaseLock($lock, $this->commodity_id, 'commodity-discard-confirm');
        });
    }

    /**
     * 废除弃置订单
     */
    public function cancel()
    {
        Helper::writeLog('commodity-discard', 'into cancel');
        Helper::writeLog('commodity-discard', $this);

        DB::transaction(function () {
            $this->state = CommodityDiscard::STATE_DELETED;
            $this->save();

            // 存在下架方案则删除下架方案
            if ($this->backlogs->count() > 0) {
                WarehouseStorageCommodityBacklog::cancelByCondition([
                    'commodity_id' => $this->commodity->id,
                    'warehouse_id' => $this->warehouse_id,
                    'source_id' => $this->id,
                    'source' => WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD
                ]);
            }
            $this->delete();
        });
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
    }
}
