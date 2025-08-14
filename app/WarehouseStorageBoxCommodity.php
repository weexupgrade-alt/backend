<?php

namespace App;

use App\Helper;
use App\Exceptions\InventoryException;
use App\Observers\UserDisableObserver;
use App\Services\Business\Charge\Manager\CommodityStorageManager;
use App\Services\Business\Charge\Manager\ReturnBulkStorageHistoryManager;
use App\Services\Internal\Notify\Feishu;
use App\Services\Internal\UserPanel\UserPanelService;
use App\Traits\CurrencyStorage;
use App\Traits\HasSnowflakePrimary;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\WarehouseStorageBoxCommodity
 *
 * @property WarehouseStorage $container
 * @property string $put_on_at
 * @property Commodity $commodity
 * @property User $user
 * @property PutawayWarehouseStorageBatch $batch
 * @property int $box_id
 * @property-read WarehouseStorageBox $box
 * @property int $id
 * @property string|null $commodity_type 产品类型
 * @property int $commodity_id 产品id
 * @property int|null $warehouse_id 仓库id
 * @property int|null $container_id 储位编号
 * @property int|null $storage_batch_id 批次表id
 * @property int $count 上架的总数
 * @property int $mounted_count 剩余库存数
 * @property string|null $storage_area 区域，rack（流通区），stack（密集区）
 * @property string|null $released_at 释放时间
 * @property string|null $last_paid_at 最后支付时间
 * @property string|null $last_executed_at 下次执行时间
 * @property string|null $next_paid_at 下次支付时间
 * @property string|null $source 来源
 * @property int|null $source_id 来源id
 * @property int|null $user_id 用户id
 * @property string|null $currency 币种参数
 * @property string|null $remark 备注
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 */
class WarehouseStorageBoxCommodity extends BoxItem implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    use CurrencyStorage;

    //protected $table = 'warehouses_storage_box_commodities';

    protected $fillable = [
        'container_id',
        'count',
        'put_on_at',
        'warehouse_id',
        'released_at',
        'last_paid_at',
        'next_paid_at',
        'last_executed_at',
        'source',
        'mounted_count',
        'commodity_id',
        'user_id',
        'currency',
        'storage_area',
        'box_id',
        'storage_batch_id',

        //原大宗字段
        'tracking_id',
        'commodity_type',
    ];

    public const FREE_DAYS = 31;
    protected $chargeManager = null;

    public static function getFilters()
    {
        return [
            AppModel::warehouseFilter(),
            [
                'type' => 'text',
                'label' => 'user_id',
                'name' => 'userId',
            ],
            [
                'type' => 'tag',
                'label' => 'models.outbound-order.filter.SKU',
                'name' => 'barCode',
                'validations' => [
                    'isAlphanumericDash' => true
                ]
            ],
            [
                'type' => 'text',
                'label' => Helper::trans('warehouse-storage-box-commodity.get-filters.container'),
                'name' => 'containerId',
                'validations' => [
                    'isAlphanumeric' => true
                ]
            ],
            [
                'type' => 'select',
                'label' => Helper::trans('warehouse-storage-box-commodity.get-filters.status'),
                'name' => 'isEnabled',
                'options' => 'enums.commodity-enable'
            ]
        ];
    }

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // , 请求批次uuid,操作人名称，操作人角色名
        return [
            sprintf("%s-%s-%s", $this->warehouse_id, $this->storage_area, $this->container_id),//仓库id-区域-储位号
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    public function commodity()
    {
        return $this->belongsTo(Commodity::class, 'commodity_id')->withTrashed();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function batch()
    {
        return $this->belongsTo(PutawayWarehouseStorageBatch::class, 'storage_batch_id');
    }


    public function getUserIdAttribute()
    {
        return $this->commodity->user_id;
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /*
    * 根据当前库龄，及货物类型，到���格表中查找当天单价
   */
    public function getCurrentPrice(array $priceTable, $getDayRange = false)
    {
        $commodityType = $this->commodity->getCommodityType();

        $originPrice = 0;
        foreach ($priceTable["price_table"] as $record) {
            $dayRange = $record['days'];

            $mather = new RangeMatcher($dayRange);

            if ($mather->matching($this->putOnDays())) {
                try {
                    // 返回库龄区间，用于获取折扣
                    if ($getDayRange) {
                        return Helper::convertProductTypeRangeFormat($dayRange);
                    }
                    $lowerCommodityType = trim(strtolower($commodityType));
                    $originPrice = $record[$lowerCommodityType] ?? $record[$commodityType];
                    return $originPrice;
                } catch (\ErrorException $e) {
                    throw new \Exception('Cant find price of bulk commodity type ' . $commodityType);
                }
            }
        }

        if ($originPrice == 0) {
            throw new \Exception('Cant find price of bulk commodity type, ' . $commodityType);
        }
        return $originPrice;
    }

    /**
     * @param $userId
     * @param $warehouseId
     * @return array
     * 获取用户仓租价格表
     */
    public static function getPriceTable($userId, $warehouseId): array
    {
        $service = app('user_panel');
        $panelConfig = $service->getVendorConfig(
            $userId,
            $warehouseId,
            UserPanelService::NAME_VENDOR_SYS_STORAGE,
            UserPanelService::TYPE_COMMON_COMMODITY,
            'price_table'
        ) ?: [];

        // 价格表配置文件
        $filePath = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => config_path() . '/storage/price_table/commodity.csv',
            Warehouse::CURRENCY_CAD => config_path() . '/storage/price_table/commodity_cad.csv'
        ], null, $warehouseId);
        // 检测是否有仓储配置文件
        /** @var string $warehousePath */
        $warehousePath = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => config_path() . "/storage/price_table/commodity_{$warehouseId}.csv",
            Warehouse::CURRENCY_CAD => config_path() . "/storage/price_table/commodity_cad_{$warehouseId}.csv",
        ], null, $warehouseId);

        $priceTableFilePath = file_exists($warehousePath) ? $warehousePath : $filePath;

        // 9月1日前使用旧的仓储费
        if (Carbon::now()->lt(Carbon::parse('2025-09-01'))) {
            $priceTableFilePath = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => config_path() . '/storage/price_table/commodity_old.csv',
                Warehouse::CURRENCY_CAD => config_path() . '/storage/price_table/commodity_cad.csv'
            ], null, $warehouseId);
        }

        $priceTable = ["price_table" => Helper::readCsv($priceTableFilePath)];
        // 存在自定义价格表则覆盖
        if (!empty($panelConfig)) {
            $panelConfig = collect($panelConfig)->filter()->all();
            $priceTable = array_merge(
                $priceTable,
                ["price_table" => $panelConfig]
            );
        }
        return $priceTable;
    }


    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            if ($this->source == WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY) {
                $this->chargeManager = new ReturnBulkStorageHistoryManager($this);
            } else {
                $this->chargeManager = new CommodityStorageManager($this);
            }
        }
        return $this->chargeManager;
    }

    public function getStorageBusySeasonAddtionChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->container->warehouse_id,
            UserPanelService::getDiscountTypeMap($this),
            UserPanelService::NAME_STORAGE_BUSY_SEASON_ADDTION,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
    }

    public function getStorageChargeDiscount($commodityType, $putOnDays)
    {
        $discountRange = $this->commodity->user->getDiscount(
            $this->box->container->warehouse_id,
            UserPanelService::getDiscountTypeMap($this),
            UserPanelService::NAME_STORAGE,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_BY_CARGO,
            $commodityType
        );
        if ($discountRange) {
            foreach ($discountRange as $dayRange => $value) {
                $mather = new RangeMatcher($dayRange);
                if ($mather->matching($putOnDays)) {
                    return $value;
                }
            }
        }
        return null;
    }


    public function getStorageChargeDiscountByPath($discountRange, $commodityType, $putOnDays)
    {
        if ($discountRange && isset($discountRange[$commodityType])) {
            foreach ($discountRange[$commodityType] as $dayRange => $value) {
                $mather = new RangeMatcher($dayRange);
                if ($mather->matching($putOnDays)) {
                    return $value;
                }
            }
        }
        return null;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function box()
    {
        return $this->belongsTo(WarehouseStorageBox::class, 'box_id');
    }

    public static function chargeableItemsQuery(array $select = null)
    {
        $query = WarehouseStorageBoxCommodity::query()
            ->where('mounted_count', '>', 0)
            ->whereHas('batch', function ($query) {
                // 但是这里从批次来源来拿取数据的话，会拿取到转运的数据，所以在下面继续判断非转运
                return $query->where('source', '!=', WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY);
            })
            ->whereHas('box.container', function ($query) {
                // 由于拿的是所有的批次，会涉及到转运批次，所以此处去除转运部分的
                return $query->where('is_transport', false);
            });

        if ($select) {
            $query->select($select);
        }
        $query->setEagerLoads([]);
        return $query;
    }

    public static function boot()
    {
        parent::boot();
        self::currencyBoot();
        self::observe(UserDisableObserver::class);

        self::saved(function ($batch) {
            $container = $batch->container;
            if (!empty($container)) {
                if (empty($container->is_transport)) {
                    // 转运储位不进行这个判断
                    if ($container->maxcount < $container->getTotalMountedCountAttribute()) {
                        $message = "储位：{$container->id},container_id: {$container->container_id} 库存大于最大容量,
                库存:{$container->getTotalMountedCountAttribute()}, 最大容量: {$container->maxcount}
                已阻止入库";
                        Helper::writeLog('container', $message);
                        Feishu::sendNotifyText($message, Feishu::LEVEL_WARN, [Feishu::TAG_STORAGE]);
                        throw new InventoryException(Helper::trans('warehouse-storage-box-commodity.saved.exceed-max-capacity', [
                            'container_id' => $container->container_id
                        ]));
                    }

                    if ($container->total_mounted_count >= $container->maxcount) {
                        $container->is_full = true;
                    } else {
                        $container->is_full = false;
                    }
                    $container->save();
                }
            }
        });
    }
}
