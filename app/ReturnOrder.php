<?php

namespace App;

use App\Exceptions\LogicException;
use App\Observers\UserDisableObserver;
use App\Services\Charge\Manager\ReturnOrderManager;
use App\Services\Inventory\AssignWarehouse;
use App\Traits\StateMachine;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class ReturnOrder extends ShippingOrder implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use StateMachine, SoftDeletes, AssignWarehouse;

    private $chargeManager = null;

    const STATE_DRAFT = 'draft';
    const STATE_CONFIRMED = 'confirmed';
    const STATE_FINISHED = 'finished';

    const SOURCE_ALI = 'ali';

    protected $table = 'return_orders';

    protected $fillable = ['ref_no', 'package_type', 'shipping_channel_key', 'remark', 'warehouse_id', 'source', 'extend_info'];

    protected $casts = [
        'price_table' => 'json',
        'extend_info' => 'array',
    ];

    protected $appends = [
        'actions'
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
                    $this->performWarehouseHandleItems();
                }
            ],
            [
                'name' => 'finish',
                'from' => static::STATE_CONFIRMED,
                'to' => static::STATE_FINISHED,
                'before' => function () {
                }
            ],
        ];

        $this->createMachine($states, $defaultState, $events);
    }

    public function humanState()
    {
        switch ($this->state) {
            case static::STATE_CONFIRMED:
                return '已确认';
            case static::STATE_DRAFT:
                return '草稿';
            case static::STATE_FINISHED:
                return '完成';
        }

        return '-';
    }

    public function scopeConfirmed($query)
    {
        return $query->whereIn('state', [
            static::STATE_CONFIRMED
        ]);
    }

    public function items()
    {
        return $this->morphMany(OrderItem::class, 'orderable');
    }

    public function shipFrom()
    {
        return $this->morphOne(OrderAddress::class, 'orderable');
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
        } else if ($this->isState(static::STATE_CONFIRMED)) {
            if (!$this->isUserDefinedChannelOrder()) {
                $actions = array_merge($actions, ['view', 'download-label']);
            }
        } else if ($this->isState(static::STATE_FINISHED)) {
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
                throw new LogicException('订单无法计算价格');
            }

            // 获取Label
            $this->getLabel();

            // 阿里订单先不生成计费
            if ($this->source != ReturnOrder::SOURCE_ALI) {
                // 保存价格表
                $this->savePriceTable();

                // 计费以及扣费
                $chargeManager = $this->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $this->warehouse_id,]);
                $chargeManager->doCharge();
            }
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

    public function deduceMessage()
    {
        return '退件订单' . $this->orderId . '扣费';
    }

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

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can("admin.return-orders.full-access", $currentWarehouse);
    }

    public function performWarehouseHandleItems()
    {
        WarehouseHandleItem::createWarehouseHandleItem(
            $this->user_id,
            User::class,
            $this->warehouse_id,
            "return-orders"
        );
        foreach ($this->items as $item) {
            WarehouseHandleItem::createWarehouseHandleItem(
                $item->commodity_id,
                Commodity::class,
                $this->warehouse_id,
                "return-orders"
            );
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

    public function getDimensions(){
        

        $length  = null;
        if ($this->actualLength) {
            $length = $this->actualLength;
        }else if(isset($this->extend_info['actualLength'])){
            $length  = $this->extend_info['actualLength'];
        }else{
            $length  = parent::getLengthAttribute();
        }

        $width = null;
        if ($this->actualWidth) {
            $width = $this->actualWidth;
        }else if(isset($this->extend_info['actualWidth'])){
            $width = $this->extend_info['actualWidth'];
        }else{
            $width = parent::getWidthAttribute();
        }

        $height = null;
        if ($this->actualHeight) {
            $height = $this->actualHeight;
        }else if(isset($this->extend_info['actualHeight'])){
            $height = $this->extend_info['actualHeight'];
        }else{
            $height = parent::getHeightAttribute();
        }

        \App\Helper::WriteLog("getDimensions","start");
        \App\Helper::WriteLog("getDimensions",[$length,$width,$height]);
        if(!\App\Helper::isDimensionsCorrect($length,$width,$height)){
            [$length,$width,$height] = \App\Helper::dimensionsCorrect($length,$width,$height);
        }
        \App\Helper::WriteLog("getDimensions",[$length,$width,$height]);
        \App\Helper::WriteLog("getDimensions","end");

        return [ 'length' => $length , 'width' => $width , 'height' => $height];

    }
    public function getLengthAttribute()
    {
        return $this->getDimensions()['length'];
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
        return $this->getDimensions()['width'];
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
        return $this->getDimensions()['height'];
        if ($this->actualHeight) {
            return $this->actualHeight;
        }

        if (isset($this->extend_info['actualHeight'])) {
            return $this->extend_info['actualHeight'];
        }

        return parent::getHeightAttribute();
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope);

        self::creating(function (ReturnOrder $model) {
            if (Helper::isAliUser($model->user_id)) {
                $model->source = static::SOURCE_ALI;
            }
        });

        self::observe(UserDisableObserver::class);
    }
}
