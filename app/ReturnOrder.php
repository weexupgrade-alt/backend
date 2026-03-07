<?php

namespace App;

use App\Exceptions\LogicException;
use App\Models\Acl\WarehouseCommodity;
use App\Models\Acl\WarehouseUser;
use App\Helper;
use App\Models\LabelChangeLog;
use App\Observers\UserDisableObserver;
use App\Observers\ValidationTrackingObserver;
use App\Services\Business\Charge\Manager\ReturnOrderManager;
use App\Services\Global\Warehouse\FeatureControlService;
use App\Services\Business\Inventory\AssignWarehouse;
use App\Services\Internal\Label\LabelService;
use App\Services\Internal\Notify\Feishu;
use App\Traits\CurrencyStorage;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\ReturnOrder
 *
 * @property string $put_on_at
 * @package App
 * @property int $id
 * @property string $orderId
 * @property array|null $price_table
 * @property string $label_image_url
 * @property string|null $label_md5
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\LabelChangeLog[] $labelChangeLogs
 * @property string|null $tracking_no
 * @property bool $label_fetched
 * @property string $state
 * @property string $shipping_channel_key
 * @property string|null $ref_no
 * @property string|null $package_type
 * @property string|null $remark
 * @property int $user_id
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $dhl_packing_id
 * @property string|null $dhl_packing_request_id
 * @property bool|null $dhl_packing_is_closeout
 * @property int $warehouse_id
 * @property string $source
 * @property array $extend_info
 * @property string $currency 多币种参数
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read mixed $actions
 * @property-read mixed $addtion_price_table
 * @property-read mixed $fule_rate
 * @property-read mixed $has_volume_weight
 * @property-read mixed $height
 * @property-read mixed $length
 * @property-read mixed $prices_table
 * @property-read mixed $raw_label_image_url
 * @property-read mixed $service_charge_rate
 * @property-read mixed $show_state
 * @property-read mixed $sort_index
 * @property-read mixed $state_table
 * @property-read mixed $total_volume
 * @property-read mixed $weight
 * @property-read mixed $width
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\OrderItem[] $items
 * @property-read int|null $items_count
 * @property-read \App\OrderAddress|null $shipFrom
 * @property-read \App\OrderAddress|null $shipTo
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 * @property-read \App\User $user
 * @property-read \App\Warehouse $warehouse
 */
class ReturnOrder extends ShippingOrder implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use StateMachine;
    use SoftDeletes;
    use AssignWarehouse;

    use CurrencyStorage;

    public $chargeManager = null;

    public const STATE_DRAFT = 'draft';
    public const STATE_CONFIRMED = 'confirmed';
    public const STATE_FINISHED = 'finished';
    public const SHOW_STATE_STOCKING = 'stocking'; // 清点中
    public const SHOW_STATE_DELETED = 'deleted'; // 已删除

    public const SOURCE_ALI = 'ali'; // deprecated ， 后面进一步观察后，和 OrderItemsController::putAway() 一起删掉

    protected $table = 'return_orders';

    protected $fillable = ['ref_no', 'package_type', 'shipping_channel_key', 'remark', 'warehouse_id', 'source', 'extend_info', 'currency', 'label_image_url', 'label_md5'];

    protected $casts = [
        'price_table' => 'json',
        'extend_info' => 'array',
    ];

    protected $appends = [
        'actions',
        'show_state',
        'prices_table',
    ];

    public $actualWeight;
    public $actualLength;
    public $actualWidth;
    public $actualHeight;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $states = [
            static::STATE_DRAFT, //草稿
            static::STATE_CONFIRMED, //已确认
            static::STATE_FINISHED //订单完成
        ];

        $defaultState = static::STATE_DRAFT;

        $events = [
            [
                'name' => 'confirm',
                'from' => static::STATE_DRAFT,
                'to' => static::STATE_CONFIRMED,
                'before' => function () {
                    $this->charge();
                },
                'after' => function () {
                    $this->performWarehouseCommodityAndUserRelation();
                }
            ],
            [
                'name' => 'finish',
                'from' => static::STATE_CONFIRMED,
                'to' => static::STATE_FINISHED,
                'before' => function () {
                    $this->put_on_at = now();
                    $this->save();
                }
            ],
        ];

        $this->createMachine($states, $defaultState, $events);
    }

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // 订单号, 请求批次uuid,操作人名称，操作人角色名
        return [
            $this->orderId,
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    public static function getFilters()
    {
        return [
            self::warehouseFilter(),
            [
                'type' => 'text',
                'label' => 'user_id',
                'name' => 'queryUserId',
            ],
            [
              'type' => 'tag',
              'label' => 'models.outbound-order.filter.barCode',
              'name' => 'queryOrderId',
              'validations' => [
                'isAlphanumericDash' => true
              ]
            ],
            [
                'type' => 'text',
                'label' => Helper::trans('return-order.get-filters.reference-no'),
                'name' => 'reference',
            ],
            [
              'type' => 'select',
              'label' => 'state',
              'name' => 'queryState',
              'options' => 'enums.return-orders.state',
            ],
            self::filterDate(),
        ];
    }

    public function humanState()
    {
        switch ($this->state) {
            case static::STATE_CONFIRMED:
                return Helper::trans('return-order.human-state.confirmed');
            case static::STATE_DRAFT:
                return Helper::trans('return-order.human-state.draft');
            case static::STATE_FINISHED:
                return Helper::trans('return-order.human-state.finished');
        }

        return '-';
    }

    public function scopeConfirmed($query)
    {
        return $query->whereIn('state', [
            static::STATE_CONFIRMED
        ]);
    }

    /**
     * items
     * @return MorphMany
     */
    public function items()
    {
        return $this->morphMany(OrderItem::class, 'orderable');
    }

    public function shipFrom()
    {
        return $this->morphOne(OrderAddress::class, 'orderable');
    }

    public function getShowStateAttribute()
    {
        $showState = $this->state;
        if (!empty($this->deleted_at)) {
            // 已删除
            return self::SHOW_STATE_DELETED;
        }

        // 查看是否是清点中状态, 只判断已确定的订单，
        // 如果订单已完成，理论上存在废弃的清点单，所以这里订单状态限制为如果是已确认的订单，那么再去查看是否符合清点中的状态
        if ($this->state == self::STATE_CONFIRMED) {
            // 获取退件订单商品详情，由于退件订单的清点是和订单商品详情挂钩的，
            //所以此处要去订单商品详情里面去拿取清点状态
            $items = $this->items;
            foreach ($items as $item) {
                if (empty($item->stockTake)) {
                    continue;
                }
                if (in_array($item->stockTake->status, InboundOrderStocktake::getStockingStatus())) {
                    return self::SHOW_STATE_STOCKING;
                }
            }
        }

        return $showState;
    }

    public function getActionsAttribute()
    {
        // view 查看
        // edit 修改
        // confirm 确认
        // delete 删除
        // edit-tracking 补充物流信息
        // download-label 下载Label（label_image_url）

        if (starts_with(\Route::currentRouteName(), 'admin')) {
            return $this->getAdminActions();
        } else {
            return $this->getUserActions();
        }
    }

    protected function getUserActions()
    {
        $actions = [];

        if ($this->deleted_at) {
            return ['view'];
        }

        if ($this->isState(static::STATE_DRAFT)) {
            $actions = array_merge($actions, ['edit', 'confirm', 'delete']);
        } elseif ($this->isState(static::STATE_CONFIRMED)) {
            if (!$this->isUserDefinedChannelOrder()) {
                $actions = array_merge($actions, ['view', 'download-label']);
            }
        } elseif ($this->isState(static::STATE_FINISHED)) {
            return ['view'];
        }

        if ($this->isUserDefinedChannelOrder()) {
            $actions = array_merge($actions, ['view', 'edit-tracking']);
        }

        return $actions;
    }

    protected function getAdminActions()
    {
        $actions = ['view'];

        if ($this->isState(static::STATE_DRAFT)) {
            $actions = array_merge($actions, ['delete']);
        }

        if (!$this->allMounted() && $this->isState(static::STATE_CONFIRMED)) {
            $actions = array_merge($actions, ['put-away']);
        }

        return $actions;
    }

    public function shipFromAddress()
    {
        return $this->shipFrom;
    }

    public function shipToAddress()
    {
        return (object) OrderAddress::warehouse($this->user, $this->warehouse_id);
    }

    public function shipItems()
    {
        return $this->items;
    }

    public function getOrderType()
    {
        return ReturnOrder::class;
    }

    public function isBillThirdParty()
    {
        return false;
    }

    public function charge()
    {
        // 自定义渠道订单暂不用扣费
        if ($this->isUserDefinedChannelOrder()) {
            return;
        }

        \DB::transaction(function () {
            if (!isset($this->priceTable['sum'])) {
                throw new LogicException(Helper::trans('return-order.charge.price-cannot-calculate'));
            }

            // 获取Label
            $this->getLabel();

            // 保存价格表
            $this->savePriceTable();

            // 计费以及扣费
            $chargeManager = $this->getChargeManager();
            $chargeManager->setMeta(['warehouse_id' => $this->warehouse_id,]);
            $chargeManager->doCharge();
        });
    }

    public function savePriceTable()
    {
        $this->price_table = $this->getPriceTable();
        $this->save();
    }

    public function chargeItems()
    {
        return $this->getChargeManager()->chargeItemsSelected();
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new ReturnOrderManager($this);
        }
        return $this->chargeManager;
    }

    // IChargeable implements
    // getOrderId在 ShippingOrder 中继承

    public function getCustomPostalCode()
    {
        return $this->shipFromAddress()->postal_code;
    }

    public function getCustomCountryCode()
    {
        return $this->shipFromAddress()->country;
    }

    public function allMounted()
    {
        return $this->items->reduce(function ($carry, $item) {
            $mounted = isset($item->meta['mount_count']);
            return $carry && $mounted;
        }, true);
    }

    public static function getOrderIdPrefix()
    {
        return 'R';
    }

    public function performWarehouseCommodityAndUserRelation()
    {
        WarehouseUser::createWarehouseUserRelation($this->warehouse_id, $this->user_id);

        /** @psalm-suppress TooFewArguments */
        foreach ($this->items()->get() as $item) {
            WarehouseCommodity::createWarehouseCommodityRelation($this->warehouse_id, $item->commodity_id);
        }
    }

    public function getWeightAttribute()
    {
        if ($this->actualWeight) {
            return $this->actualWeight;
        }

        if (isset($this->extend_info['actualWeight'])) {
            return $this->extend_info['actualWeight'];
        }

        return parent::getWeightAttribute();
    }

    public function getLengthAttribute()
    {
        if ($this->actualLength) {
            return $this->actualLength;
        }

        if (isset($this->extend_info['actualLength'])) {
            return $this->extend_info['actualLength'];
        }

        return parent::getLengthAttribute();
    }

    public function getWidthAttribute()
    {
        if ($this->actualWidth) {
            return $this->actualWidth;
        }

        if (isset($this->extend_info['actualWidth'])) {
            return $this->extend_info['actualWidth'];
        }

        return parent::getWidthAttribute();
    }

    public function getHeightAttribute()
    {
        if ($this->actualHeight) {
            return $this->actualHeight;
        }

        if (isset($this->extend_info['actualHeight'])) {
            return $this->extend_info['actualHeight'];
        }

        return parent::getHeightAttribute();
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * label 修改记录
     * @return MorphMany
     */
    public function labelChangeLogs()
    {
        return $this->morphMany(LabelChangeLog::class, 'orderable');
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
        self::currencyBoot();
        // 注册观察者，监听 creating事件，进行tracking_no的参数验证
        self::observe(ValidationTrackingObserver::class);

        self::observe(UserDisableObserver::class);
        self::creating(
            function ($model) {
                $warehouseId = $model->warehouse_id ?: Commodity::currentWarehouse();
                // 检查仓库是否支持创建退件单
                FeatureControlService::checkWarehouseFeature($warehouseId, FeatureControlService::FEATURE_RETURN_CREATE);
                if (isset($model->shipping_channel_key)) {
                    // 检查渠道是否支持创建退件单
                    FeatureControlService::checkChannelFeature($model->shipping_channel_key, FeatureControlService::FEATURE_RETURN_CREATE, $warehouseId);
                }
            }
        );
        self::updating(
            function ($model) {
                /** @var ReturnOrder $model */
                // 更新 label_image_url 时，进行 label 一致性检查
                // label_image_url 有值，label_md5 有值，label_image_url 有变动
                if ($model->isDirty('label_image_url') && $model->label_md5 && $model->label_image_url) {
                    $model->validateLabelConsistency($model->label_image_url);
                }

                // 如果 渠道 或者 仓库发生改变 则需要重新检查是否仓库或者渠道支持
                if ($model->isDirty('shipping_channel_key') || $model->isDirty('warehouse_id')) {
                    $warehouseId = $model->warehouse_id ?: Commodity::currentWarehouse();
                    // 检查仓库是否支持创建退件单
                    FeatureControlService::checkWarehouseFeature($warehouseId, FeatureControlService::FEATURE_RETURN_CREATE);
                    if (isset($model->shipping_channel_key)) {
                        // 检查渠道是否支持创建退件单
                        FeatureControlService::checkChannelFeature($model->shipping_channel_key, FeatureControlService::FEATURE_RETURN_CREATE, $warehouseId);
                    }
                }
            }
        );
    }

    /**
     * 验证 label 一致性
     * @param string $labelImageUrl
     * @param bool $realTime 是否实时验证，默认 true
     */
    public function validateLabelConsistency(string $labelImageUrl, bool $realTime = true)
    {
        // 类型： getlabel
        if (strpos($labelImageUrl, 'getlabel') !== false) {
            preg_match('/getlabel-[^?.]+/', $labelImageUrl, $matches);
            $labelMd5SuffixFromUrl = $matches[0] ?? 'no md5 suffix from url matched';
            $labelMd5SuffixFromDb = $this->label_md5;

            // 查询最新的 label_change_logs
            $latestLabelChangeLog = $this->labelChangeLogs()->orderByDesc('id')->first();
            $labelMd5SuffixFromLastLog = $latestLabelChangeLog?->label_md5 ?? 'no md5 suffix from last log matched';

            $waitCheckStrings = [
                'labelMd5SuffixFromUrl' => $labelMd5SuffixFromUrl,
                'labelMd5SuffixFromDb' => $labelMd5SuffixFromDb,
                'labelMd5SuffixFromLastLog' => $labelMd5SuffixFromLastLog,
            ];

            if ($realTime) {
                // 构造 label_md5
                $labelInfo = $this->getLabelInfoForMd5();
                $waitCheckStrings['labelMd5SuffixFromNow'] = LabelService::getLabelMd5Suffix($labelInfo, 'getlabel', $this->orderId);
            }

            LabelService::validateLabelConsistency($labelImageUrl, $waitCheckStrings, $this->orderId, 'getlabel');
        } else {
            $msg = "订单:{$this->orderId} 更新 label_image_url 异常，类型非「getlabel」, labelImageUrl:{$labelImageUrl}";
            Helper::WriteLog('validate-outbound-orders-label-consistency', $msg);
            Feishu::sendNotifyText($msg, Feishu::LEVEL_ERROR);
        }
    }

    /**
     * rename label image url
     * @param string $filename
     * @return string
     */
    public function renameLabelImageUrl(string $filename)
    {
        // 包含 ignore 的文件名，直接返回原始文件名
        if (str_contains($filename, 'ignore')) {
            return $filename;
        }

        // 构造 label_md5
        $labelInfo = $this->getLabelInfoForMd5();
        $labelMd5Suffix = LabelService::getLabelMd5Suffix($labelInfo, 'getlabel', $this->orderId);

        $this->label_md5 = $labelMd5Suffix;
        $this->save();

        // 把文件名按照 . 分割为两部分
        $filenameParts = explode('.', $filename);

        // 把文件名的后缀替换为 label_md5 后缀
        $filenameParts[0] .= $labelMd5Suffix;
        $newFileName = implode('.', $filenameParts);

        // 重命名 label_image_url
        Helper::renameOssFile($filename, $newFileName);

        // 保存 label_change_logs
        $this->labelChangeLogs()->create([
            'change_type'     => 'getlabel',
            'label_image_url' => $newFileName,
            'label_md5'       => $this->label_md5,
        ]);

        return $newFileName;
    }

    /**
     * get label info for md5
     * @return array
     */
    public function getLabelInfoForMd5()
    {
        $labelInfo = parent::getLabelInfoForMd5();

        // 用户自定义渠道
        if ($this->isUserDefinedChannelOrder()) {
            $labelInfo = [
                'tracking_no' => $this->tracking_no,
            ];
        }

        return $labelInfo;
    }

    /**
     * 获取Label
     */
    public function getLabel()
    {
        parent::getLabel();
    }

    protected function getBackendTaskMark()
    {
    }
}
