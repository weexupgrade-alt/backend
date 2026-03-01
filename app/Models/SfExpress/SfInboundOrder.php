<?php

namespace App\Models\SfExpress;

use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\Jobs\SfExpress\SfInboundOrderConfirmStatus;
use App\Jobs\SfExpress\SfInboundOrderStatusChange;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Abstract\SfService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business\SfInboundOrdersService;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;
use Throwable;

/**
 * Class SfInboundOrder
 *
 * @package App\Models\SfExpress
 * @property int          $id
 * @property int          $user_id                           所属至美通用户ID
 * @property int          $sf_user_id                        关联 sf_users 表的 id 字段
 * @property int       $inbound_order_id                  关联的至美通入库单ID
 * @property string       $state                             订单状态
 * @property string       $transaction_id                    事务ID，去重用
 * @property string       $company_code                      货主编码
 * @property string       $warehouse_code                    仓库编码
 * @property string|null  $monthly_account                   月结账号
 * @property string       $receipt_id                        入库单号
 * @property string       $erp_order                         订单号码
 * @property string       $erp_order_type                    客户订单类型
 * @property string       $sf_order_type                     顺丰订单类型(10/20/30/40/50/60)
 * @property Carbon|null  $order_date                        订单日期(客户ERP生成时间)
 * @property string|null  $buyer                             采购员
 * @property string|null  $buyer_phone                       采购员联系方式
 * @property Carbon       $scheduled_receipt_date            预计收货时间
 * @property string       $vendor_code                       供应商代码
 * @property string|null  $original_order_no                 原销售订单号
 * @property string|null  $note                              采购订单备注
 * @property string|null  $license_plate_number              车辆号
 * @property string|null  $driver                            司机
 * @property string|null  $driver_calls                      司机电话
 * @property string|null  $trade_platform                    交易平台
 * @property string|null  $trade_order                       平台交易号
 * @property string|null  $carrier_code                      承运商编码
 * @property float|null   $total_weight                      总重量(g)
 * @property float|null   $total_volume                      总体积(cm3)
 * @property float|null   $tay_num                           预报总托数
 * @property float|null   $box_num                           预报总箱数
 * @property int          $transport_type                    运输方式
 * @property bool|null    $need_clearance_doc                是否需要清关文件
 * @property string|null  $vat                               税号
 * @property array|null   $details                           入库单箱子详情
 * @property array|null   $details_put_away                  入库单箱子详情上架情况
 * @property Carbon|null  $put_away_date                   首次上架时间
 * @property string|null  $international_type                国际系统来源
 * @property string|null  $abnormal_reason                   异常原因
 * @property string|null  $delete_reason                     删除原因
 * @property string|null  $user_def1                         预留字段1
 * @property string|null  $user_def2                         预留字段2
 * @property string|null  $user_def3                         预留字段3
 * @property string|null  $user_def4                         预留字段4
 * @property string|null  $user_def5                         预留字段5
 * @property string|null  $user_def6                         预留字段6
 * @property string|null  $user_def7                         预留字段7
 * @property string|null  $user_def8                         预留字段8
 * @property string|null  $user_def9                         预留字段9
 * @property string|null  $user_def10                        预留字段10
 * @property string|null  $user_def11                        预留字段11
 * @property string|null  $user_def12                        预留字段12
 * @property string|null  $user_def13                        预留字段13
 * @property string|null  $user_def14                        预留字段14
 * @property string|null  $user_def15                        预留字段15
 * @property string|null  $user_def16                        预留字段16
 * @property string|null  $user_def17                        预留字段17
 * @property string|null  $user_def18                        预留字段18
 * @property string|null  $user_def19                        预留字段19
 * @property string|null  $user_def20                        预留字段20
 * @property Carbon|null  $created_at
 * @property Carbon|null  $updated_at
 * @property Carbon|null  $deleted_at
 * @property Carbon|null  $close_date                        关单时间
 *
 *
 * @property InboundOrder $inboundOrder
 *
 */
class SfInboundOrder extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use SoftDeletes;
    use AuditableTrait;
    use StateMachine;

    public string $order_type = SfInboundOrder::class;
    public const STATE_DRAFT = 'draft';//草稿
    public const STATE_ACCEPTED = 'accepted';//接单成功
    public const STATE_RESERVED = 'reserved';//已预约入库 => 到仓
    public const STATE_ON_SHELVES = 'on_shelves';//已上架 => 卸货 + 收货 + 上架
    public const STATE_CANCELLED = 'cancelled';//订单取消成功
    public const DELETE_REASON_SYSTEM_CONFIRM_FAIL = 'system_confirm_fail';
    public const DELETE_SF_REASON = 'SF deleted';
    /*
     * 顺丰入库单状态如下
     * 1. 到仓
     * 2. 卸货
     * 3. 收货
     * 4. 上架
     *
     * 至美通入库状态与顺丰入库状态映射关系解释如下
     * 1. 草稿 (draft)
     * 2. 已确认-接单成功 (accepted) - 至美通接单
     * 3. 已预约 (reserved) - 顺丰到仓
     * 4. 已上架 (on_shelves) -  卸货 + 收货 + 上架
     *
     * 解释：
     * 1. 由于至美通没有相关「卸货 + 收货 + 上架」相关数据支撑
     * 2. 「卸货 + 收货 + 上架」都需要对于「货物清点数量」有要求提供数量，而至美通在未上架前清点数据不全
     * 3. 所以这三个状态「卸货+收货+上架」统一对应「至美通上架状态」
     */
    // 顺丰入库状态码
    public const STATE_SF_ARRIVED = '10';//3.22 入库到仓回传
    public const STATE_SF_UNLOAD = '20';//3.23 入库卸货回传
    public const STATE_SF_RECEIVED = '30';//3.24 入库收货回传
    public const STATE_SF_SHELVED = '40';//3.25 入库上架回传


    // 顺丰运输类型 - 至美通运输类型映射 //partly:散卡 express:快递 full:整柜
    public const SF_TRANSPORT_TYPE_MAP = [
        '1' => 'express', // 空运
        '2' => 'full', // 海运整柜
        '3' => 'partly', // 海运散货
        '4' => 'express', // 陆运
        '5' => 'full', // 陆运整柜
        '6' => 'express', // 快递
        '7' => 'partly', // 铁运散货
    ];
    public const SF_TRANSPORT_TYPE_BIG_MAP = [
        '1' => 'Express', // 空运
        '2' => 'Full', // 海运整柜
        '3' => 'Partly', // 海运散货
        '4' => 'Express', // 陆运
        '5' => 'Full', // 陆运整柜
        '6' => 'Express', // 快递
        '7' => 'Partly', // 铁运散货
    ];

    // 顺丰柜型-判断装载类型（仅适用于整柜）
    // 默认 SF 装载类型为落地柜，具体让管理员在入库的时候选择
    public const SF_CABINET_TYPE = InboundOrder::LOAD_TYPE_FLOOR; // 落地柜

    protected $fillable = [
        'user_id',
        'sf_user_id',
        'inbound_order_id',
        'state', // 订单状态
        'transaction_id',
        'company_code',
        'warehouse_code',
        'monthly_account',
        'receipt_id',
        'erp_order',
        'erp_order_type',
        'sf_order_type',
        'order_date',
        'buyer',
        'buyer_phone',
        'scheduled_receipt_date',
        'vendor_code',
        'original_order_no',
        'note',
        'license_plate_number',
        'driver',
        'driver_calls',
        'trade_platform',
        'trade_order',
        'carrier_code',
        'total_weight',
        'total_volume',
        'tay_num',
        'box_num',
        'transport_type',
        'need_clearance_doc',
        'vat',
        'international_type',
        'close_date',// 关单时间
        'details', // 关联的入库单明细，JSON 格式存储
        'details_put_away', // 关联的入库单-上架明细
        'put_away_date', // 首次上架时间
        'cabinets', // 仓库柜信息，JSON 存储
        'vehicles', // 运输车辆信息，JSON 存储
        'delete_reason', // 删除备注
        'user_def1',
        'user_def2',
        'user_def3',
        'user_def4',
        'user_def5',
        'user_def6',
        'user_def7',
        'user_def8',
        'user_def9',
        'user_def10',
        'user_def11',
        'user_def12',
        'user_def13',
        'user_def14',
        'user_def15',
        'user_def16',
        'user_def17',
        'user_def18',
        'user_def19',
        'user_def20',
    ];

    protected $casts = [
        'order_date'             => 'datetime',
        'put_away_date'          => 'datetime',
        'scheduled_receipt_date' => 'datetime',
        'close_date'             => 'datetime',
        'details'                => 'array',
        'details_put_away'       => 'array',
        'cabinets'               => 'array',
        'vehicles'               => 'array',
    ];

    /*
     * ------------------------------------------------------------------
     * 1) details 订单明细 (含必选字段)
     * ------------------------------------------------------------------
     * details: [
     *   {
     *     "ErpOrderLineNum": "1",      // ERP行号 (必选) 同单内唯一
     *     "SkuNo": "SKU-001",          // 商品编码 (必选)
     *     "ItemName": "无线蓝牙耳机",    // 商品名称 (可选)
     *     "ItemUom": "EA",             // 商品单位 (可选) 默认 EA
     *     "ItemQuantity": 2,           // 数量 (必选) Number(19,5)
     *     "ItemPrice": 150.00,         // 单价 (可选) Number(19,5)
     *     "ItemInputPrice": 120.00,    // 商品进价 (可选)
     *     "PackingCategory": "STANDARD", // 包装类别 (可选)
     *     "BomAction": "N",            // 是否组合商品 Y/N (可选, 默认N)
     *     "IsPresent": "N",            // 是否赠品 Y/N (可选, 默认N)
     *     "IsVirtualProduct": "N",     // 是否虚拟商品 Y/N (可选, 默认N)
     *     "InventoryStatus": "10",     // 库存状态 10正品 20次品 (可选)
     *     "Lot": null,                 // 批号 (可选)
     *     "Location": "A1",            // 库位 (可选)
     *     "Note": "首批订单",          // 明细备注 (可选)
     *     "CurrencyCode": "CNY",       // 币种 (可选)
     *     "LotAttr1": null,            // 批号属性1 (可选)
     *     "LotAttr2": null,            // 批号属性2 (可选)
     *     "LotAttr3": null,            // 批号属性3 (可选)
     *     "LotAttr4": null,            // 批号属性4 (可选)
     *     "LotAttr5": null,            // 批号属性5 (可选)
     *     "LotAttr6": null,            // 批号属性6 (可选)
     *     "LotAttr7": null,            // 批号属性7 (可选)
     *     "LotAttr8": null,            // 批号属性8 (可选)
     *     "LotAttr9": null,            // 批号属性9 (可选)
     *     "LotAttr10": null,           // 批号属性10 (可选)
     *     "LotAttr11": null,           // 批号属性11 (可选)
     *     "LotAttr12": null,           // 批号属性12 (可选)
     *     "UserDef1": null,            // 预留字段1 (可选)
     *     "UserDef2": null,            // 预留字段2 (可选)
     *     "UserDef3": null,            // 预留字段3 (可选)
     *     "UserDef4": null,            // 预留字段4 (可选)
     *     "UserDef5": null,            // 预留字段5 (可选)
     *     "UserDef6": null,            // 预留字段6 (可选)
     *     "UserDef7": null,            // 预留字段7 (可选)
     *     "UserDef8": null,            // 预留字段8 (可选)
     *     "SerialNumbers": [           // 序列号数组 (可选)
     *       {
     *         "SerialNumber": "SN001", // 序列号 (可选)
     *         "UserDef1": null,        // 预留字段 (可选)
     *         "UserDef2": null,
     *         "UserDef3": null,
     *         "UserDef4": null,
     *         "UserDef5": null,
     *         "UserDef6": null,
     *         "UserDef7": null,
     *         "UserDef8": null
     *       }
     *     ]
     *   }
     * ]
     *
     * ------------------------------------------------------------------
     * 2) cabinets 柜信息 (全部可选)
     * ------------------------------------------------------------------
     * cabinets: [
     *   {
     *     "CabinetNo": "C001",   // 柜号 (可选)
     *     "CabinetType": 1,      // 柜型 (可选)
     *     "CabinetNum": 2.0      // 柜数量 (可选)
     *   }
     * ]
     *
     * ------------------------------------------------------------------
     * 3) vehicles 车辆信息 (全部可选)
     * ------------------------------------------------------------------
     * vehicles: [
     *   {
     *     "VehicleNo": "V001",    // 车辆号 (可选)
     *     "VehicleType": 2,       // 车型 (可选)
     *     "VehicleNum": 1.0       // 车数 (可选)
     *   }
     * ]
     *
     */

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $events = [
            [
                'name'   => 'accept',//完成接单
                'from'   => static::STATE_DRAFT,
                'to'     => static::STATE_ACCEPTED,
                'after'  => function () {
                    $this->afterAccept();
                }
            ],
            [
                'name' => 'reserved',//完成到仓-收货,至美通内部「已预约」
                'from' => static::STATE_ACCEPTED,
                'to'   => static::STATE_RESERVED
            ],
            [
                'name' => 'cancel_reserved',//取消预约
                'from' => static::STATE_RESERVED,
                'to'   => static::STATE_ACCEPTED
            ],
            [
                'name' => 'finished',// 上架完成
                'from' => [static::STATE_RESERVED, static::STATE_ACCEPTED],
                'to'   => static::STATE_ON_SHELVES,
                'before' => function () {
                    $this->chargeOrder();
                },
            ],
            [
                'name'  => 'cancel',
                'from'  => [static::STATE_DRAFT, static::STATE_ACCEPTED, static::STATE_RESERVED],
                'to'    => static::STATE_CANCELLED,
                'after' => function () {
                    // 取消后续操作
                    $this->afterCancel();
                }
            ],
            [
                // 回滚草稿
                'name'  => 'approve_failed',
                'from'  => [static::STATE_ACCEPTED],
                'to'    => static::STATE_DRAFT,
                'after' => function () {
                    $this->afterRollback();
                }
            ]
        ];

        $this->createMachine(self::getStatesList(), self::STATE_DRAFT, $events);
    }

    public static function getStatesList(): array
    {
        return [
            static::STATE_DRAFT,        // 草稿
            static::STATE_ACCEPTED,     // 已确认-接单成功
            static::STATE_RESERVED,     // 已预约
            static::STATE_ON_SHELVES,   // 已上架
            static::STATE_CANCELLED,    // 已取消=至美通-删除
        ];
    }

    /**
     * 关联用户
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    /**
     * @return HasOne
     *
     * 关联至美通入库单
     */
    public function inboundOrder(): HasOne
    {
        return $this->hasOne(InboundOrder::class, 'id', 'inbound_order_id');
    }

    /**
     * 取消操作
     *
     * @throws LogicException
     */
    public function afterCancel(): void
    {
        if (isset($this->inboundOrder)) {
            // 判断可删除的状态
            if (in_array($this->inboundOrder->state, $this->inboundOrder->adminCanDeleteStates(), true)) {
                $this->delete_reason = self::DELETE_SF_REASON;
                $this->save();
                $this->inboundOrder->delete();
                $this->delete();
            } else {
                throw new LogicException(
                    Helper::trans('task-admin-warehouse-entries-delete.do-job.state-not-allowed-delete')
                );
            }
        }
    }

    /**
     * @desc 存储入库单到至美通系统
     * @return void
     * @throws Throwable|LogicException
     */
    public function storeInboundOrder(): void
    {
        /** @var SfInboundOrdersService $service */
        $service = SfService::getService(self::class);
        $service->storeInboundOrder($this);
    }

    /**
     * @desc 接单成功后，更新入库单状态
     * @return void
     * @throws Throwable
     */
    public function afterAccept(): void
    {
        SfInboundOrderConfirmStatus::dispatch($this, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('sf-express:inbound-order-confirm-status')->afterCommit();
    }

    /**
     * @desc 确认失败 回滚草稿
     * @throws LogicException
     */
    public function afterRollback(): void
    {
        $this->inboundOrder->runEvent('approve_failed');// 回滚草稿
    }

    /**
     * @desc 获取入库单-产品SKU对应的至美通商品ID
     *
     * @return array
     * @throws Throwable
     */
    public function getInboundOrderProductIds(): array
    {
        $skuNos = array_column($this->details['detail'], 'sku_no');
        return SfCommodity::query()
            ->whereIn('sku_no', $skuNos)
            ->pluck('commodity_id', 'sku_no')
            ->toArray();
    }

    /**
     * 是否已经关单
     *
     * @return bool
     */
    public function isClosed(): bool
    {
        return isset($this->close_date) && $this->close_date != null;
    }

    /**
     * 至美通入库上架
     * 1. 需要推送 卸货 - 收货 - 上架 - 明细回推顺丰
     * 2. 需要判断本次入库单上架的数量+历史上架数量 是否大于入库数量，如果大于则回推明细到顺丰接口需要给到「关单」时间
     * 3. 首次上架需要存储SF 入库单 表的上架时间
     *
     * 判断条件：
     * 1. 是否是顺丰单
     * 2. 是否已经关单，如果关单-不需要推送
     *
     * 关单条件：
     *
     * @param  int  $stockTakeId  // 本次上架的盘点ID
     */
    public function putAwayChange(int $stockTakeId): void
    {
        # 判断是否已经关单
        if ($this->isClosed()) {
            return;
        }
        $inboundOrder = $this->inboundOrder;
        SfInboundOrderStatusChange::dispatch(
            $inboundOrder,
            self::STATE_RESERVED,
            self::STATE_ON_SHELVES,
            SfInboundOrder::STATE_SF_UNLOAD,
            $stockTakeId, // 批次数据Id
            Helper::getCurrentRequestUUidAndUserAndRoleName()
        )->onQueue('sf-express:inbound-order-status-change')->afterCommit(); //卸货状态回传

        SfInboundOrderStatusChange::dispatch(
            $inboundOrder,
            self::STATE_RESERVED,
            self::STATE_ON_SHELVES,
            SfInboundOrder::STATE_SF_RECEIVED,
            $stockTakeId, // 批次数据Id
            Helper::getCurrentRequestUUidAndUserAndRoleName()
        )->onQueue('sf-express:inbound-order-status-change')->afterCommit(); //收货状态回传

        SfInboundOrderStatusChange::dispatch(
            $inboundOrder,
            self::STATE_RESERVED,
            self::STATE_ON_SHELVES,
            SfInboundOrder::STATE_SF_SHELVED,
            $stockTakeId, // 批次数据Id
            Helper::getCurrentRequestUUidAndUserAndRoleName()
        )->onQueue('sf-express:inbound-order-status-change')->afterCommit(); //上架状态回传
    }

    /**
     * 至美通入库单可多次上架，首次上架即计费
     * SF订单首次上架不计费，关单后才进行计费
     */
    public function chargeOrder(): void
    {
        if ($this->isClosed()) {
            $this->inboundOrder->chargePrice();
        }
    }
}
