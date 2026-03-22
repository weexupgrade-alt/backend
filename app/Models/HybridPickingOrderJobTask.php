<?php

namespace App\Models;

use App\AdminUser;
use App\Commodity;
use App\Helper;
use App\OutboundOrder;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\HybridPickingOrderJobTask
 *
 * @property-read BelongsTo $orderable
 * @package App\Models
 * @property int $id
 * @property int $job_id 关联作业ID
 * @property int $warehouse_id 所属仓库编号
 * @property int $container_id 储位ID
 * @property string $storage_area 区域类型
 * @property int $user_id 用户ID
 * @property int $commodity_id 商品ID
 * @property int $orderable_id 关联订单ID
 * @property string $order_sn 关联订单SN
 * @property string|null $order_line_id 任务相关的订单行号
 * @property string|null $order_task_id 与任务相关的订单任务标识符
 * @property string $state 任务状态
 * @property string $cust_owner 客户或客户标识符
 * @property string|null $site_id 上架作业的站点标识
 * @property string|null $task_status 任务状态
 * @property string $task_type 正在执行的任务类型
 * @property int $task_sequence
 * @property int $task_sub_sequence
 * @property int $task_travel_priority
 * @property string $task_location 仓库位置
 * @property string|null $task_zone 仓库区域
 * @property string|null $task_work_area 仓库工作区域
 * @property int|null $task_qty 任务数量
 * @property int|null $exec_qty 拣选数量
 * @property string|null $exec_user 完成任务的用户
 * @property string|null $exec_date 完成的日期
 * @property string|null $exec_robot 完成任务的
 * @property string|null $exception_code 拣选异常代码
 * @property string|null $exception_reason CODE为SHORT时额外参数
 * @property string $item_no 商品编码SKU
 * @property string $item_upc 商品barcode
 * @property string|null $item_desc 物品描述
 * @property string|null $item_style 物品样式
 * @property string|null $item_color 物品颜色
 * @property string|null $item_size 物品大小
 * @property string|null $item_length 物品长
 * @property string|null $item_width 物品宽
 * @property string|null $item_height 物品高
 * @property string|null $item_weight 物品重量
 * @property string|null $item_image_url 物品的图像URL
 * @property string|null $lot_no 物品的批号
 * @property bool|null $capture_lot_no 是否在拣选过程中捕获批号
 * @property string|null $serial_no 物品的序列号
 * @property bool|null $capture_serial_no 是否在拣选过程中捕获序列号
 * @property int|null $capture_serial_no_qty 需要捕获的序列号数量
 * @property string|null $exec_barcode 用于确认拣选的物品的条形码的值
 * @property string|null $custom_1
 * @property string|null $custom_2
 * @property string|null $custom_3
 * @property string|null $custom_4
 * @property string|null $custom_5
 * @property string|null $custom_6
 * @property string|null $custom_7
 * @property string|null $custom_8
 * @property string|null $custom_9
 * @property string|null $custom_10
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property bool $order_completed 对应出库单是否已经分拣完成
 * @property int|null $scan_user_id 扫描管理员ID
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read mixed $scan_user_name
 * @property-read \App\Models\HybridPickingOrderJob|null $job
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\HybridPickingOrderJobPicking[] $picks
 * @property-read int|null $picks_count
 */
class HybridPickingOrderJobTask extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;
    use SoftDeletes;

    public const STATE_CREATED = 'CREATED';
    public const STATE_PROCESSING = 'PROCESSING';
    public const STATE_PICKED = 'PICKED'; // // 已取货
    public const STATE_PICKCOMPLETED = 'PICKCOMPLETED'; // 多件订单，拣货完成，需要二次分拣
    public const STATE_SORTED = 'SORTED'; // 已拣货
    public const STATE_SCANNED = 'SCANNED'; // 已扫描
    public const STATE_OUTBOUND = 'OUTBOUND'; // 已出库
    public const STATE_COMPLETED = 'COMPLETED';
    public const STATE_DELETED = 'DELETED';
    public const STATE_FAILED = 'FAILED';
    public const STATE_CANCELED = 'CANCELED';

    public const TASK_TYPE_PICK = 'PICK';
    public const TASK_TYPE_PUT = 'PUT';
    public const TASK_TYPE_PACK = 'PACK';


    public const EXCEPTION_CODE_SHORT = 'SHORT';
    public const EXCEPTION_CODE_TOTEFULL = 'TOTEFULL';
    public const EXCEPTION_CODE_DAMAGED = 'DAMAGED';

    protected $fillable = [
        'job_id',
        'warehouse_id',
        'container_id',
        'storage_area',
        'user_id',
        'commodity_id',
        'orderable_id',
        'order_sn',
        'order_line_id',
        'order_task_id',
        'state',
        'cust_owner',
        'site_id',
        'task_status',
        'task_type',
        'task_sequence',
        'task_sub_sequence',
        'task_travel_priority',
        'task_location',
        'task_zone',
        'task_work_area',
        'task_qty',
        'exec_qty',
        'exec_user',
        'exec_date',
        'exec_robot',
        'exception_code',
        'exception_reason',
        'item_no',
        'item_upc',
        'item_desc',
        'item_style',
        'item_color',
        'item_size',
        'item_length' ,
        'item_width',
        'item_height',
        'item_weight',
        'item_image_url',
        'lot_no',
        'capture_lot_no',
        'serial_no',
        'capture_serial_no',
        'capture_serial_no_qty',
        'exec_barcode',
        'resort_qty'
    ];
    protected $appends = [
        'scan_user_name', // 显示扫描管理员名字
        'old_barcodes', // 旧条码
    ];

    public static function boot()
    {
        parent::boot();

        self::creating(function ($model) {
            $model->order_task_id = $model->id;
        });

        self::deleting(function (HybridPickingOrderJobTask $model) {
            // 将 task 更新已删除状态
            $model->state = self::STATE_DELETED;
            $model->save();
        });
    }

    public static function getStateLists()
    {
        return [
            self::STATE_CREATED,
            self::STATE_PROCESSING,
            self::STATE_PICKED,
            self::STATE_SORTED,
            self::STATE_SCANNED,
            self::STATE_OUTBOUND,
            self::STATE_COMPLETED,
            self::STATE_DELETED,
            self::STATE_FAILED,
            self::STATE_CANCELED
        ];
    }

    public static function getTaskTypes()
    {
        return [
            self::TASK_TYPE_PICK,
            self::TASK_TYPE_PACK,
        ];
    }

    /**
     * 拣货作业
     * @return BelongsTo
     */
    public function job()
    {
        return $this->belongsTo(HybridPickingOrderJob::class, 'job_id');
    }

    /**
     * 任务拣选列表
     * @return HasMany
     */
    public function picks()
    {
        return $this->hasMany(HybridPickingOrderJobPicking::class, 'task_id')->withTrashed();
    }

    /**
     *
     * @return BelongsTo
     */
    public function orderable()
    {
        return $this->belongsTo(OutboundOrder::class, 'orderable_id')->withTrashed();
    }

    /**
     * 关联产品
     * @return mixed
     */
    public function commodity()
    {
        return $this->belongsTo(Commodity::class, 'commodity_id')->withTrashed();
    }

    /**
     * 获取扫描管理员姓名
     */
    public function getScanUserNameAttribute()
    {
        $userName = '';
        if ($this->scan_user_id) {
            $adminUser = AdminUser::find($this->scan_user_id);
            if ($adminUser) {
                $userName = $adminUser->name;
            }
        }
        return $userName;
    }

    /**
     * 产品旧条码
     */
    public function getOldBarcodesAttribute()
    {
        return $this->commodity->platformBarCodes ?? '';
    }

    /**
     * @desc 保存图片地址时候自动转换为oss相对路径 这里取的是商品的图片 会有一个问题商品图片更新的时候这里的图片地址不会更新
     * @param $itemImageUrl
     * @return void
     */
    public function setItemImageUrlAttribute($itemImageUrl): void
    {
        $this->attributes['item_image_url'] = Helper::ossPath($itemImageUrl);
    }

    /**
     * @desc 获取商品图片地址
     * @param $itemImageUrl
     * @return string|null
     */
    public function getItemImageUrlAttribute($itemImageUrl): ?string
    {
        return Helper::ossUrl($itemImageUrl);
    }

    /**
     * 根据出库单标记拣货作业已扫描
     * @param int $orderId
     * @return void
     */
    public static function orderScanned(int $orderId)
    {
        $tasks = self::where('orderable_id', $orderId)->where('state', self::STATE_SORTED)->get();
        foreach ($tasks as $task) {
            $task->state = self::STATE_SCANNED;
            $task->save();
            // 拣货作业检查是否都已扫描
            $task->job->checkTaskScaned();
        }
    }

    /**
     * 根据出库单标记拣货作业已出库
     * @param int $orderId
     * @return void
     */
    public static function orderOutbound(int $orderId)
    {
        // 查询已分拣和已扫描的任务
        $tasks = self::where('orderable_id', $orderId)->whereIn('state', [
            self::STATE_SCANNED,
            self::STATE_SORTED,
            self::STATE_FAILED, //人工拣货
            self::STATE_PICKCOMPLETED
        ])->get();
        foreach ($tasks as $task) {
            $task->state = self::STATE_OUTBOUND;
            $task->save();
            // 拣货作业检查是否都已出库
            $task->job->checkTaskOutbounded();
        }
    }
    /**
     * 根据出库单标记拣货作业已完成
     * @param int $orderId
     * @return void
     */
    public static function orderComplete(int $orderId)
    {
        $tasks = self::where('orderable_id', $orderId)->where('state', self::STATE_OUTBOUND)->get();
        foreach ($tasks as $task) {
            $task->state = self::STATE_COMPLETED;
            $task->order_completed = true;
            $task->save();
            // 拣货作业检查是否都已完成
            $task->job->checkTaskCompleted();
        }
    }

    public function canPick()
    {
        return in_array($this->state, [
            self::STATE_PROCESSING
        ]);
    }

    public function canPickComplete()
    {
        return in_array($this->state, [
            self::STATE_PROCESSING,
            self::STATE_PICKED,
            self::STATE_FAILED
        ]);
    }

    public function canPut()
    {
        return in_array($this->state, [
            self::STATE_PICKCOMPLETED
        ]);
    }
}
