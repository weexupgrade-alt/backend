<?php

namespace App;

use DNS1D;
use Storage;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Interfaces\PrintAble;
use App\Traits\StateMachine;
use GuzzleHttp\Promise;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Log;
use zgldh\QiniuStorage\QiniuStorage;
use OwenIt\Auditing\Contracts\Auditable;
use App\Services\ERP\MaBangService;
use App\Services\ERP\TongToolService;
use App\Services\Charge\IChargeable;
use App\Services\Inventory\AssignWarehouse;

/**
 * App\OutboundOrder
 *
 * @property int $id
 * @property string $orderId
 * @property string|null $shipping_channel_key
 * @property string|null $tracking_no
 * @property string|null $ref_no
 * @property string $package_type
 * @property string $state
 * @property string $type
 * @property float $weight
 * @property string|null $remark
 * @property array|null $meta
 * @property int $user_id
 * @property int|null $batch_id
 * @property string|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property bool $label_fetched
 * @property array|null $label_response
 * @property float|null $actual_weight
 * @property float|null $actual_length
 * @property float|null $actual_width
 * @property float|null $actual_height
 * @property array|null $additional_charges
 * @property float|null $shipping_charge
 * @property float|null $shipping_charge_discount
 * @property float|null $service_charge
 * @property float|null $service_charge_rate
 * @property float|null $fule_charge
 * @property float|null $processing_charge
 * @property float|null $processing_charge_discount
 * @property float|null $packing_charge
 * @property string|null $label_image_url
 * @property array|null $price_table
 * @property string|null $dhl_packing_id
 * @property string|null $dhl_packing_request_id
 * @property bool|null $dhl_packing_is_closeout
 * @property string|null $cn22_form_url
 * @property string|null $shop_name
 * @property string|null $scan_order_at
 * @property string $order_type
 * @property int|null $entry_id
 * @property string|null $sku_info
 * @property string $dimension_unit
 * @property bool $is_package
 * @property int $package_id
 * @property string|null $erp_name
 * @property string|null $erp_order_id
 * @property bool $fedex_packing_is_closeout
 * @property int $warehouse_id
 * @property string|null $delivery_info
 * @property string|null $delivered_time
 * @property string|null $arrived_shipping_time
 * @property bool $is_imported
 * @property bool $osm_packing_is_closeout
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read mixed $addtion_price_table
 * @property-read mixed $fule_rate
 * @property-read mixed $has_volume_weight
 * @property-read mixed $height
 * @property-read mixed $length
 * @property-read mixed $prices_table
 * @property-read mixed $raw_label_image_url
 * @property-read mixed $sort_image_url
 * @property-read mixed $sort_image_urls
 * @property-read mixed $sort_index
 * @property-read mixed $width
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\OrderItem[] $items
 * @property-read int|null $items_count
 * @property-read \App\UserManagerProfit $profit
 * @property-read \App\OrderAddress $shipTo
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 * @property-read \App\User $user
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\UserStatement[] $userStatements
 * @property-read int|null $user_statements_count
 * @property-read \App\Warehouse $warehouse
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ShippingOrder byRefNo($ref_no)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ShippingOrder byTracking($tracking)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder confirmed()
 * @method static bool|null forceDelete()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder newQuery()
 * @method static \Illuminate\Database\Query\Builder|\App\OutboundOrder onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder query()
 * @method static bool|null restore()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereActualHeight($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereActualLength($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereActualWeight($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereActualWidth($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereAdditionalCharges($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereArrivedShippingTime($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereBatchId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereCn22FormUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereDeliveredTime($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereDeliveryInfo($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereDhlPackingId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereDhlPackingIsCloseout($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereDhlPackingRequestId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereDimensionUnit($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereEntryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereErpName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereErpOrderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereFedexPackingIsCloseout($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereFuleCharge($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereIsImported($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereIsPackage($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereLabelFetched($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereLabelImageUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereLabelResponse($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereOrderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereOrderType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereOsmPackingIsCloseout($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder wherePackageId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder wherePackageType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder wherePackingCharge($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder wherePriceTable($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereProcessingCharge($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereProcessingChargeDiscount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereRefNo($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereRemark($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereScanOrderAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereServiceCharge($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereServiceChargeRate($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereShippingChannelKey($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereShippingCharge($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereShippingChargeDiscount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereShopName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereSkuInfo($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereTrackingNo($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereWarehouseId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OutboundOrder whereWeight($value)
 * @method static \Illuminate\Database\Query\Builder|\App\OutboundOrder withTrashed()
 * @method static \Illuminate\Database\Query\Builder|\App\OutboundOrder withoutTrashed()
 * @mixin \Eloquent
 */
class OutboundOrder extends ShippingOrder implements
    PrintAble,
    Auditable,
    IChargeable
{
    use \OwenIt\Auditing\Auditable;
    use AssignWarehouse;

    private $chargeManager = null;
    public $chargeOrderType = null;
    public $transferCount = 0;

    const STATE_DRAFT = 'draft';
    const STATE_WAITING_FOR_SORT = 'waiting_for_sort';
    const STATE_SORTING = 'sorting';
    const STATE_SORTED = 'sorted';
    const STATE_UNCHARGED = 'uncharged';
    const STATE_CHARGING = 'charging';
    const STATE_FINISHED = 'finished';

    const TYPE_DIRECT_ORDER = 'direct_order';
    const TYPE_OUTBOUND_ORDER = 'outbound_order';
    const TYPE_RETURN_ORDER = 'return_order';

    use StateMachine;
    use SoftDeletes;

    protected $with = [
        'items.commodity',
        'shipTo',
        'items.commodity.rack',
        'items.commodity.stack',
    ];

    protected $table = 'outbound_orders';

    protected $fillable = [
        'shipping_channel_key',
        'tracking_no',
        'ref_no',
        'package_type',
        'weight',
        'remark',
        'shop_name',
        'scan_order_at',
        'sku_info',
        'is_package',
        'is_imported',
        'erp_order_id',
        'erp_name',
        'warehouse_id',
        'user_id',
        'delivery_info',
        'delivered_time',
        'arrived_shipping_time',
    ];

    protected $casts = [
        'label_response' => 'json',
        'meta' => 'json',
        'additional_charges' => 'json',
        'price_table' => 'json',
    ];

    protected $appends = [
        'shipping_charge_discount',
        'processing_charge_discount',
        'fule_rate',
        'service_charge_rate',
        'price_table',
        'width',
        'length',
        'height',
        'prices_table',
        'has_volume_weight',
    ];

    protected function confirmToState()
    {
        return static::STATE_WAITING_FOR_SORT;
    }

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $states = [
            static::STATE_DRAFT, //草稿
            static::STATE_WAITING_FOR_SORT, //等待分拣
            static::STATE_SORTING, // 分拣中
            static::STATE_SORTED, // 分拣完成
            static::STATE_UNCHARGED, //未扣费
            static::STATE_CHARGING, // 扣费中
            static::STATE_FINISHED, //订单完成
        ];

        $defaultState = static::STATE_DRAFT;

        $events = [
            [
                'name' => 'confirm',
                'from' => static::STATE_DRAFT,
                'to' => $this->confirmToState(),
                'before' => function () {
                    $this->beforeConfirm();
                },
                'after' => function () {
                    $this->translationOrderInfo();
                },
            ],
            [
                'name' => 'cancel_confirm',
                'from' => static::STATE_WAITING_FOR_SORT,
                'to' => static::STATE_DRAFT,
                'after' => function () {
                    $this->clearDhlCn22();
                    $this->voidLabel();
                },
            ],
            [
                'name' => 'sort',
                'from' => static::STATE_WAITING_FOR_SORT,
                'to' => static::STATE_SORTING,
                'before' => function () {
                    $this->startSort();
                },
            ],
            [
                'name' => 'cancel_sort',
                'from' => static::STATE_SORTING,
                'to' => static::STATE_WAITING_FOR_SORT,
                'before' => function () {
                    $this->cancelSort();
                },
            ],
            [
                'name' => 'finish_sort',
                'from' => static::STATE_SORTING,
                'to' => static::STATE_SORTED,
                'before' => function () {
                    $this->finishSort();
                },
            ],
            [
                //检查完成 进入到未扣费状态
                'name' => 'check_finish',
                'from' => static::STATE_SORTED,
                'to' => static::STATE_UNCHARGED,
                'before' => function () {
                    $this->checkFinish();

                    // 需要计算体积重量
                    if ($this->getHasVolumeWeightAttribute()) {
                        $channel = $this->getShippingChannel();

                        if ($channel->isUPS()) {
                            $this->getUpsCharge();
                        } elseif ($channel->isFEDEX()) {
                            $this->getFedexCharge();
                        } elseif ($channel->isEXP()) {
                        } else {
                            $promise = $this->getChargeAsync();
                            Promise\settle($promise)->wait();
                        }
                    }
                },
            ],
            [
                'name' => 'check_revert',
                'from' => static::STATE_UNCHARGED,
                'to' => static::STATE_SORTED,
            ],
            [
                'name' => 'deduce_failed',
                'from' => static::STATE_SORTED,
                'to' => static::STATE_UNCHARGED,
            ],
            [
                'name' => 'deduce_success',
                'from' => [
                    static::STATE_SORTED,
                    static::STATE_UNCHARGED,
                    static::STATE_CHARGING,
                ],
                'to' => static::STATE_FINISHED,
                'after' => function () {
                    // 保存价格表
                    $this->savePriceTable();
                    // 扣减库存
                    $this->deduceInventory();
                    // 计算是否要覆盖实重
                    $this->calCommodityWeight();
                },
            ],
            [
                'name' => 'run_charge',
                'from' => [static::STATE_SORTED, static::STATE_UNCHARGED],
                'to' => static::STATE_CHARGING,
            ],
            [
                'name' => 'revert_charge',
                'from' => [static::STATE_CHARGING, static::STATE_SORTED],
                'to' => static::STATE_UNCHARGED,
            ],
        ];

        $this->createMachine($states, $defaultState, $events);
    }

    public function userStatements()
    {
        return $this->hasMany(UserStatement::class, 'orderable');
    }

    public function shipTo()
    {
        return $this->morphOne(OrderAddress::class, 'orderable');
    }

    public function items()
    {
        return $this->morphMany(OrderItem::class, 'orderable');
    }

    public function profit()
    {
        return $this->morphOne(UserManagerProfit::class, 'orderable');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function changedErrorOrder($error)
    {
        if ($this->erp_name == 'mabang') {
            $mabangService = new MaBangService();
            $items = [];
            $row['orderId'] = $this->erp_order_id;
            $row['errorMessage'] = trim($error);
            $items[] = $row;

            $mabangService->changedErrorOrder($this->user, $items);
        }
    }

    public function translationOrderInfo()
    {
        if ($this->erp_name == 'mabang') {
            $mabangService = new MaBangService();
            $items = [
                [
                    'orderId' => $this->erp_order_id,
                    'trackNumber' => $this->tracking_no,
                    'orderWeight' => round($this->actual_weight, 2),
                    'shippingCost' => sprintf("%.2f", $this->moneyExchange()),
                    'isDeliverGoods' => 1,
                ],
            ];
            $mabangService->translationOrderInfo($this->user, $items);
        }
        if ($this->erp_name == 'tongtool') {
            $tongtoolService = new TongToolService();
            $tongtoolService->sendTrackingNumber(
                $this->erp_order_id,
                $this->tracking_no
            );
        }
    }

    public function moneyExchange()
    {
        if (\Redis::exists('exchange')) {
            $exchange = \Redis::get('exchange');
        } else {
            $url =
                'http://op.juhe.cn/onebox/exchange/currency?from=USD&to=CNY&key=39bd3aa059b39efa6b488183b42041b1';
            $res = file_get_contents($url);
            $res = json_decode($res);
            if ($res->error_code == 0) {
                $exchange = $res->result[0]->exchange;
                \Redis::set('exchange', $exchange);
            }
        }

        return sprintf("%.2f", $this->price_table['sum'] * $exchange);
    }

    public function scopeConfirmed($query)
    {
        return $query->whereIn('state', [
            static::STATE_WAITING_FOR_SORT,
            static::STATE_SORTING,
        ]);
    }

    public function scopeCanDeleted($query)
    {
        return $query->whereIn('state', [
            static::STATE_DRAFT,
            static::STATE_WAITING_FOR_SORT,
        ]);
    }

    public function scopeDecideTrashed($query)
    {
        if (AdminUser::isSpecialAdmin()) {
            return $query->withTrashed();
        } else {
            return $query;
        }
    }

    // 用户看到的 已确认状态
    public function isUserConfirmedState()
    {
        return in_array($this->state, [
            static::STATE_WAITING_FOR_SORT,
            static::STATE_SORTING,
        ]);
    }

    public function canDelete($isAdmin = false)
    {
        $canDeleted = [
            static::STATE_DRAFT,
            static::STATE_WAITING_FOR_SORT,
        ];

        if ($isAdmin) {
            $canDeleted = array_merge($canDeleted, [
                static::STATE_SORTING,
                static::STATE_SORTED,
            ]);
        }

        return in_array($this->state, $canDeleted) && is_null($this->deleted_at);
    }

    public function hasScanOrderAt()
    {
        return in_array($this->state, [
            static::STATE_UNCHARGED,
            static::STATE_CHARGING,
            static::STATE_FINISHED,
        ]);
    }

    public function hasSortingCount()
    {
        return in_array($this->state, [
            static::STATE_SORTING,
            static::STATE_SORTED,
            static::STATE_UNCHARGED,
            static::STATE_CHARGING,
        ]);
    }

    public function hasSorted()
    {
        return in_array($this->state, [
            static::STATE_SORTED,
            static::STATE_UNCHARGED,
            static::STATE_CHARGING,
            static::STATE_FINISHED,
        ]);
    }

    public function humanState()
    {
        switch ($this->state) {
            case static::STATE_SORTED:
                return '等待出库';
            case static::STATE_DRAFT:
                return '草稿';
            case static::STATE_WAITING_FOR_SORT:
                return '等待分拣';
            case static::STATE_SORTING:
                return '分拣中';
            case static::STATE_UNCHARGED:
                return '已分拣 未扣费';
            case static::STATE_CHARGING:
                return '扣费中';
            case static::STATE_FINISHED:
                return '发货完成';
        }
    }

    //分拣ID
    public function getSortIndexAttribute()
    {
        $item = $this->items->first();
        return $item->commodity->rackContainerId();
    }

    public function getHasVolumeWeightAttribute()
    {
        $channel = $this->getShippingChannel();
        if (is_null($channel)) {
            return false;
        }

        $attributes = $channel->toArray();
        return !empty($attributes['vol_weight_parameter']) ? true : false;
    }

    //开始分拣
    public function startSort()
    {
        $this->items->each(function ($item) {
            $item->commodity->addSortingCount(
                $item->count,
                $this->warehouse_id
            );
        });
    }

    //取消分拣
    public function cancelSort()
    {
        $this->batch_id = null;
        $this->deduceSortingCount();
    }

    // 完成分拣
    public function finishSort()
    {
    }

    public function deduceSortingCount()
    {
        $this->items->each(function ($item) {
            $item->commodity->deduceSortingCount(
                $item->count,
                $this->warehouse_id
            );
        });
    }

    public function beforeConfirm()
    {
        $this->validateOrderItems();
        $this->validateShippingChannel();
        $this->getLabel();
    }

    public function validateOrderItems()
    {
        $skus = array_count_values(
            collect($this->items)
                ->pluck('commodity_id')
                ->all()
        );

        // 检查同订单内是否包含多个SKU
        $skuPerCount = collect($skus)->first(function ($value, $key) {
            return $value != 1;
        });

        if ($skuPerCount) {
            throw new LogicException(
                '订单不可包含多个相同产品，请检查并删除多余产品'
            );
        }
    }

    public function validateShippingChannel($throw = true, $scanParams = null)
    {
        $width =
            $scanParams && $scanParams['width']
            ? $scanParams['width']
            : $this->width;
        $length =
            $scanParams && $scanParams['length']
            ? $scanParams['length']
            : $this->length;
        $height =
            $scanParams && $scanParams['height']
            ? $scanParams['height']
            : $this->height;
        $weight =
            $scanParams && $scanParams['weight']
            ? $scanParams['weight']
            : $this->weight;

        if (is_null($this->shipping_channel_key)) {
            throw new LogicException('请填写订单物流渠道');
        }

        $shippingChannel = $this->getShippingChannel();

        if ($shippingChannel->getAttribute('disabled') == 'true') {
            throw new LogicException(
                $this->shipping_channel_key . '已禁用，请核对'
            );
        }

        if (
            !$shippingChannel->canUseChannel($this->order_type, $this->user_id)
        ) {
            throw new LogicException(
                $this->shipping_channel_key . '渠道不可用 请选择其他渠道'
            );
        }

        // 无偏远地区价格表且命中偏远地区邮编
        if (
            $shippingChannel->isRemoteZone($this->getCustomPostalCode()) &&
            !$shippingChannel->getAttribute('remote_price_table')
        ) {
            throw new LogicException(
                '邮编' . $this->getCustomPostalCode() . '不在服务区域内'
            );
        }

        \Log::info("validateShippingChannel => " . json_encode([$this->orderId, "ItemsCount: {$this->items->count()}", $this->shipping_channel_key, $weight, $length, $width, $height]));
        $errors = $shippingChannel->available(
            $weight,
            $length,
            $width,
            $height
        );

        if ($throw && count($errors) > 0) {
            throw new LogicException(
                "物流渠道限制：\n" .
                    $this->shippingChannelErrorsToString($errors)
            );
        } else {
            Log::info(json_encode($errors));
            return count($errors) > 0;
        }
    }

    public function shippingChannelErrorsToString($errors)
    {
        $res = '';
        foreach ($errors as $error) {
            $res .= "条件：{$error['attribute']}，要求: {$error['limit']}，实际：{$error['tester']} \n";
        }

        return $res;
    }

    // 完成扫描
    public function checkFinish()
    {
        $channel = ShippingChannel::get($this->shipping_channel_key);

        // $actualWeight = $this->actual_weight;
        // $weight = $this->itemsWeight();

        // 实际重量与数据一致 或 非可转换渠道，不转换
        // $actualWeight == $weight ||
        if (!$channel->canTransformPackage()) {
            return;
        }

        // 如果当前渠道是大包，则转小包
        if ($channel->isPlusPackage()) {
            $this->shipping_channel_key = $channel->transform2NormalPackage();
            $channel = ShippingChannel::get($this->shipping_channel_key);
        }

        // 试试小包渠道是否符合要求
        $errors = $this->validateShippingChannel(false);

        // 小包渠道不符合要求，转回大包
        if ($errors) {
            $this->shipping_channel_key = $channel->transform2PlusPackage();
        }

        $this->save();
    }

    /**
     * 扣费
     * IChargeable implements
     * @throws LogicException
     * @throws UserStatementException
     */
    public function charge()
    {
        if (!isset($this->priceTable['sum'])) {
            throw new LogicException('订单无法计算价格');
        }

        if ($this->state == static::STATE_CHARGING) {
            throw new LogicException('订单扣费中，无法重复扣费');
        }

        if (!$this->canRunEvent('run_charge')) {
            throw new LogicException('订单不是已分拣或未扣费状态, 无法扣费..');
        }

        // 扣费中状态
        $this->runEvent('run_charge');
        // 分发到待扣费队列
        Jobs\ChargeJob::dispatch($this)->onQueue('charge');
    }

    // IChargeable implements
    public function revertCharge()
    {
        $this->runEvent('revert_charge');
    }

    // IChargeable implements
    public function runCharge()
    {
        \DB::transaction(function () {
            if (!isset($this->priceTable['sum'])) {
                throw new LogicException('订单无法计算价格');
            }

            if (!$this->canRunEvent('deduce_success')) {
                throw new LogicException(
                    '订单不是已分拣或未扣费状态, 无法扣费...'
                );
            }

            // 保存计费价目明细、保存PriceTable、减库存
            $this->runEvent('deduce_success');

            // 计费以及扣费
            $chargeManager = $this->getChargeManager();
            $chargeManager->doCharge();

            // 推荐奖励
            $this->user->sendRecommendRewardIfNeeded();
        });
    }

    //扣减库存
    public function deduceInventory()
    {
        $this->items->each(function ($item) {
            $manager = $item->getInventoryManager(
                InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER
            );
            $manager->setExternalData(['warehouse_id' => $this->warehouse_id]);
            $manager->setMeta('出库单单号：' . $this->orderId);
            $manager->doInventory();
        });
    }

    //保存价格表
    public function savePriceTable()
    {
        $this->price_table = $this->getPriceTable();
        $this->save();
    }

    public function chargeItems()
    {
        return $this->getChargeManager()->chargeItemsSelected();
    }

    public function supportOrderType($orderType)
    {
        return in_array($orderType, [
            static::TYPE_OUTBOUND_ORDER,
            static::TYPE_DIRECT_ORDER,
            static::TYPE_RETURN_ORDER,
        ]);
    }

    public function getChargeOrderType()
    {
        if (!$this->chargeOrderType) {
            $this->chargeOrderType =
                $this->order_type ?? static::TYPE_OUTBOUND_ORDER;
        }

        return $this->chargeOrderType;
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $orderType = $this->getChargeOrderType();

            if (!$this->supportOrderType($orderType)) {
                throw new LogicException('不支持扣费的订单类型');
            }

            $this->chargeManager = $this->chargeItemsMap()[$orderType];
        }
        return $this->chargeManager;
    }

    // IChargeable implements
    // getOrderId在 ShippingOrder 中继承

    protected function chargeItemsMap()
    {
        return [
            static::TYPE_DIRECT_ORDER => new Services\Charge\Manager\DirectOrderManager(
                $this
            ),
            static::TYPE_OUTBOUND_ORDER => new Services\Charge\Manager\OutboundOrderManager(
                $this
            ),
            static::TYPE_RETURN_ORDER => new Services\Charge\Manager\ReturnOrderClaimManager(
                $this
            ),
        ];
    }

    //重新称重
    public function calCommodityWeight()
    {
        //判断订单是否是单一SKU单件货物
        $items = $this->items;
        if (count($items) == 1) {
            //如果是单一sku单件货物 ，则查找最新的相同sku的5个订单，同样也是要单一sku
            $fromTimeStr = "2018-04-01 10:00:00";
            $needDBCommodityIds[] = $items[0]->commodity_id;
            $orders = OrderItem::getOnlyOneSKUSmallOutBoundOrders(
                $fromTimeStr,
                $needDBCommodityIds
            );
            $weight = [];
            foreach ($orders as $val) {
                $order = OutboundOrder::find($val->orderable_id);
                $orderItems = isset($order->items) ? $order->items : [];
                if (count($orderItems) == 1) {
                    //计算商品的裸重 如果订单有包材则减去包材重量

                    if ($order->packing_id) {
                        //查找包材并获取重量
                        $package = PackingMaterial::find($order->package_id);
                        $weight[] = $order->actual_weight - $package->weight;
                    } else {
                        $weight[] = $order->actual_weight;
                    }
                }
            }
            if (!empty($weight)) {
                $c = Commodity::where('id', $items[0]->commodity_id)->first();
                $c->weight = max($weight);
                $c->save();
            }
        }
    }

    // 确认出库单撤回草稿，清空DHL与CN22特殊字段
    public function clearDhlCn22()
    {
        $this->dhl_packing_is_closeout = null;
        $this->dhl_packing_id = null;
        $this->dhl_packing_request_id = null;
        $this->save();
    }

    public function voidLabel()
    {
        $api = $this->getChannelApi();
        $api->voidShipping();
        $this->tracking_no = null;
        $this->save();
    }

    public function deduceMessage()
    {
        return '出库订单' . $this->orderId . '扣费';
    }

    public function getLabelImageUrlAttribute()
    {
        $imageUrl = parent::getLabelImageUrlAttribute();

        if ($this->isUserDefinedChannelOrder()) {
            return $imageUrl;
        }

        if ($this->returnOrderIDLabel()) {
            return $this->orderIdImageUrl();
        }

        if (is_null($imageUrl)) {
            return null;
        }

        $labelImage = $imageUrl . $this->labelParams();

        if ($this->needBarCodeOnLabel()) {
            $labelImage = $this->addBarCodeToImage($labelImage);
        }

        return $labelImage;
    }

    public function getCn22FormUrlAttribute()
    {
        if (isset($this->attributes['cn22_form_url'])) {
            return QiniuStorage::disk('qiniu')
                ->downloadUrl($this->attributes['cn22_form_url'])
                ->__toString();
        }

        return null;
    }

    public function getSortImageUrlAttribute()
    {
        if ($this->isUserDefinedChannelOrder()) {
            $url = $this->sortImageUrl() . $this->labelParams();
            return str_replace('|', '?', $url);
        } else {
            return $this->label_image_url;
        }
    }

    /**
     * 包含CN22Form的分拣单
     */
    public function getSortImageUrlsAttribute()
    {
        $images = [];
        if ($this->sort_image_url) {
            $images[] = $this->sort_image_url;
        }

        if ($this->cn22_form_url) {
            $images[] = $this->cn22_form_url;
        }

        return $images;
    }

    public function addBarCodeToImage($imageUrl)
    {
        $sign = md5($imageUrl);
        $fileKey = 'sort-image-of' . $sign . $this->orderId;
        $filePath = public_path($fileKey . '.png');
        $url = '/' . $fileKey . '.png';

        if (file_exists($filePath)) {
            return $url;
        }

        $image = imagecreatefromjpeg($imageUrl);
        $barCodePath = DNS1D::getBarcodePNGPath($this->orderId, "C39E", 2, 200);
        $barCodeImage = imagecreatefrompng($barCodePath);
        imagecopy(
            $image,
            $barCodeImage,
            50,
            250,
            0,
            0,
            imagesx($barCodeImage),
            imagesy($barCodeImage)
        );
        $text_color = imagecolorallocate($image, 0, 0, 0);

        imagettftext(
            $image,
            25,
            0,
            80,
            imagesy($barCodeImage) + 300,
            $text_color,
            storage_path('/fonts/SourceSansPro-Regular.ttf'),
            $this->orderId
        );

        imagepng($image, $filePath);
        imagedestroy($image);

        return $url;
    }

    // 使用订单ID生成条码
    public function orderIdImageUrl()
    {
        $image = imagecreate(600, 300);
        imagecolorallocate($image, 255, 255, 255);
        $text_color = imagecolorallocate($image, 0, 0, 0);

        $barCodePath = DNS1D::getBarcodePNGPath($this->orderId, "C39E", 2, 200);
        $barCodeImage = imagecreatefrompng($barCodePath);
        imagecopy(
            $image,
            $barCodeImage,
            10,
            10,
            0,
            0,
            imagesx($barCodeImage),
            imagesy($barCodeImage)
        );

        imagettftext(
            $image,
            25,
            0,
            160,
            imagesy($barCodeImage) + 45,
            $text_color,
            storage_path('/fonts/SourceSansPro-Regular.ttf'),
            $this->orderId
        );
        imagettftext(
            $image,
            25,
            0,
            190,
            imagesy($barCodeImage) + 85,
            $text_color,
            storage_path('/fonts/SourceSansPro-Regular.ttf'),
            "made in China"
        );
        $fileKey = 'order-id-image-of' . $this->orderId;
        $filePath = public_path($fileKey . '.png');
        imagepng($image, $filePath);

        $data = file_get_contents($filePath);
        $base64 = 'data:image/png;base64,' . base64_encode($data);

        imagedestroy($image);
        @unlink($filePath);

        return $base64;
    }

    /**
     * 分拣单的地址
     *
     * 分拣单用于分拣时打印标签 除自定义渠道之外的订单，都是Label
     * 自定义渠道订单的分拣单 为系统生成图片
     */
    public function sortImageUrl()
    {
        $image = imagecreate(1200, 1800);
        imagecolorallocate($image, 255, 255, 255);
        $text_color = imagecolorallocate($image, 0, 0, 0);

        $barCodePath = DNS1D::getBarcodePNGPath($this->orderId, "C39E", 2, 200);
        $barCodeImage = imagecreatefrompng($barCodePath);
        imagecopy(
            $image,
            $barCodeImage,
            10,
            10,
            0,
            0,
            imagesx($barCodeImage),
            imagesy($barCodeImage)
        );

        imagettftext(
            $image,
            25,
            0,
            80,
            imagesy($barCodeImage) + 50,
            $text_color,
            storage_path('/fonts/SourceSansPro-Regular.ttf'),
            $this->orderId
        );
        $fileKey = 'sort-image-of' . $this->orderId;
        $filePath = public_path($fileKey . '.png');
        imagepng($image, $filePath);
        imagedestroy($image);
        Storage::disk('qiniu')->put($fileKey, file_get_contents($filePath));
        $this->label_image_url = $fileKey;

        return $this->label_image_url;
    }

    /**
     * Label URL参数
     *
     * @return string
     */
    public function labelParams()
    {
        $desc = $this->itemsToDescription();
        $descB64 = str_replace(
            '/',
            '_',
            str_replace('+', '-', base64_encode($desc))
        );

        $watermarkParams = $this->getShippingChannel()->labelWaterMarkQueryParams();

        return '|watermark/2/text/' .
            $descB64 .
            '/fontsize/800' .
            $watermarkParams;
    }

    /**
     * Label上写字函数
     *
     * @param string $itemTarget
     *
     * @return string
     */
    public function itemsToDescription($itemTarget = '')
    {
        $firstLine = [];
        $secondLine = [];
        $thirdLine = [];

        $warehouse = Warehouse::find($this->warehouse_id);
        $warehouseCode = $warehouse ? $warehouse->state : "IL";
        $hasPackage = $this->is_package ? " PKG" : "";
        $firstLine[] = $warehouseCode . $hasPackage . "\r\n";

        foreach ($this->items as $item) {
            $commodity = $item->commodity;
            if (!$commodity) {
                continue;
            }

            $firstLine[] = "{$commodity->barCode} * {$item->count}" . "\r\n";
            $secondLine[] = "{$commodity->SKU} * {$item->count}" . "\r\n";
            $thirdLine[] = "{$commodity->inventoryToDescription($this->warehouse_id
            )}";
        }

        if (isset($this->sku_info) && $this->sku_info) {
            $firstLine[] = $this->sku_info;
        }

        if ($itemTarget === 'barCode') {
            return join(';', $firstLine);
        } elseif ($itemTarget === 'SKU') {
            return join(';', $secondLine);
        } elseif ($itemTarget === 'inventory') {
            return join(';', $thirdLine);
        }

        return join('', $firstLine) .
            "\r\n" .
            join('', $secondLine) .
            "\r\n" .
            join('; ', $thirdLine);
    }

    /**
     * 订单要打印的Label M5渠道包含CN22Form
     */
    public function printLabelImages()
    {
        $images = [];

        if ($this->label_image_url) {
            $images[] = $this->label_image_url;
        }

        if ($this->cn22_form_url) {
            $images[] = $this->cn22_form_url;
        }

        return $images;
    }

    public function stockOut(): bool
    {
        foreach ($this->items as $item) {
            if ($item->commodity && !$item->isSufficiency()) {
                return true;
            }
        }
        return false;
    }

    public function fromAddress()
    {
        return OrderAddress::warehouse($this->user);
    }

    public function changeShippingChannel($newChannel)
    {
        \DB::transaction(function () use ($newChannel) {
            if ($newChannel == $this->shipping_channel_key) {
                throw new LogicException('新渠道和旧渠道一致');
            }

            $beforePrice = $this->price_table;

            $this->shipping_channel_key = $newChannel;

            //如果订单是已扣费的状态 需要补扣订单费用
            if ($this->isState(static::STATE_FINISHED)) {
                $newPrice = $this->getPriceTable();
                if (isset($newPrice['error'])) {
                    throw new LogicException(
                        '无法计算新渠道价格：' . $newPrice['error']
                    );
                }

                $priceDifference = $newPrice['sum'] - $beforePrice['sum'];

                if ($priceDifference > 0) {
                    //需要补扣金额
                    $this->user->deduceBalance(
                        $priceDifference,
                        '订单变更渠道',
                        $this->orderId
                    );
                }

                if ($priceDifference < 0) {
                    $this->user->addBalance(
                        $priceDifference,
                        '订单变更渠道',
                        $this->orderId
                    );
                }

                $this->savePriceTable();
                // TODO 这种费用调整不太好改 待优化
                $this->getChargeManager()->syncChargeDetails();
            }

            // 除去草稿状态之外的订单 变更时要获取新渠道的Label
            if (!$this->isState(static::STATE_DRAFT)) {
                $this->getLabel();
            }
            $this->save();
        });
    }

    /**
     * get order's weight
     *
     * if this is no actual weight setting, using calc weight
     *
     * @return float
     */
    public function getWeightAttribute()
    {
        $volWeight = 0;
        $weight = $this->actual_weight ?? parent::getWeightAttribute();

        $channel = $this->getShippingChannel();
        $volWeightParameter = $channel->getAttribute('vol_weight_parameter');

        // 对体积重有要求的渠道，返回体积重与实际重中大的
        if ($volWeightParameter) {
            $volWeight = $this->getVolumeWeight($volWeightParameter);
        }

        return max($weight, $volWeight);
    }

    /**
     * get order width
     *
     * if not set order actual width
     * using items max width instead
     *
     */
    public function getWidthAttribute()
    {
        if ($this->actual_width) {
            return new DimensionWithUnit(
                $this->actual_width,
                $this->dimension_unit
            );
        }

        return parent::getWidthAttribute();
    }

    /**
     * get order length
     *
     * if not set order actual length
     * using items max length instead
     *
     */
    public function getLengthAttribute()
    {
        if ($this->actual_length) {
            return new DimensionWithUnit(
                $this->actual_length,
                $this->dimension_unit
            );
        }

        return parent::getLengthAttribute();
    }

    /**
     * get order height
     *
     * if not set order actual height
     * using items sum height instead
     *
     */
    public function getHeightAttribute()
    {
        if ($this->actual_height) {
            return new DimensionWithUnit(
                $this->actual_height,
                $this->dimension_unit
            );
        }

        return parent::getHeightAttribute();
    }

    public function requestRefund()
    {
        if (is_null($this->tracking_no)) {
            return false;
        }

        $api = $this->getChannelApi();
        $response = $api->voidShipping();
        return $response;
    }

    public function shipFromAddress()
    {
        return (object) $this->fromAddress();
    }

    public function shipToAddress()
    {
        return $this->shipTo;
    }

    public function shipItems()
    {
        return $this->items;
    }

    public function getCustomPostalCode()
    {
        return $this->shipToAddress()->postal_code;
    }

    public function getCustomCountryCode()
    {
        return $this->shipToAddress()->country;
    }

    public static function getOrderIdPrefix()
    {
        return 'O';
    }

    public function printBarCode()
    {
        return $this->orderId;
    }

    public function printLine1()
    {
        return $this->orderId;
    }

    public function printLine2()
    {
        return $this->sku_info;
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            "admin.outbound-orders.full-access",
            $currentWarehouse
        );
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());

        self::created(function (OutboundOrder $model) {
            WarehouseHandleItem::createWarehouseHandleItem(
                $model->user_id,
                User::class,
                $model->warehouse_id,
                "outbound-orders"
            );
            foreach ($model->items as $item) {
                WarehouseHandleItem::createWarehouseHandleItem(
                    $item->commodity_id,
                    Commodity::class,
                    $model->warehouse_id,
                    "outbound-orders"
                );
            }
        });

        self::updated(function (OutboundOrder $model) {
        });

        self::deleting(function (OutboundOrder $model) {
            // 作废订单 减少占用数量
            if ($model->hasSortingCount()) {
                $model->deduceSortingCount();
            }
        });

        self::deleted(function (OutboundOrder $model) {
            $model->requestRefund();
        });
    }
}
