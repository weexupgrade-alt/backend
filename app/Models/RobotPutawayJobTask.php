<?php

namespace App\Models;

use App\Helper;
use App\Services\Business\Notify\NotifyServer;
use App\Services\External\Robot\RobotPutawayService;
use App\Services\Internal\Notify\Feishu;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use App\WarehouseStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\RobotPutawayJobTask
 *
 * @property int $id
 * @property int $job_id 关联作业ID
 * @property int $warehouse_id 所属仓库编号
 * @property int $container_id 储位ID
 * @property string $storage_area 区域类型
 * @property int $user_id 用户ID
 * @property int $bin_id 料箱ID
 * @property int $commodity_id 商品ID
 * @property string $state 任务状态
 * @property string|null $inner_license_plate 任务的内部许可证板
 * @property int $orderable_id 关联订单ID
 * @property string $order_sn 关联订单SN
 * @property string|null $order_line_id 任务相关的订单行号
 * @property string|null $order_task_id 与任务相关的订单任务标识符
 * @property string $orderable_type 关联订单类型
 * @property string $cust_owner 客户或客户标识符
 * @property string|null $site_id 上架作业的站点标识
 * @property string|null $task_status 任务状态
 * @property string $task_type 正在执行的任务类型
 * @property int $task_travel_priority
 * @property string $task_location 仓库位置
 * @property string|null $task_zone 仓库区域
 * @property string|null $task_work_area 仓库工作区域
 * @property int|null $task_qty 任务数量
 * @property int|null $exec_qty 执行任务数量
 * @property string|null $exec_user 完成任务的用户
 * @property string|null $exec_date 任务完成日期
 * @property string|null $exec_robot 任务完成的机器人
 * @property string $item_no 商品编码SKU
 * @property string $item_upc 商品barcode
 * @property string|null $item_desc 物品描述
 * @property string|null $item_style 物品样式
 * @property string|null $item_color 物品颜色
 * @property string|null $item_size 物品大小
 * @property string|null $item_length 物品长
 * @property string|null $item_width 物品宽
 * @property string|null $item_height 物品高
 * @property string|null $item_weight 物品重
 * @property string|null $item_image_url 物品的图像URL
 * @property string|null $lot_no 物品的批号
 * @property string|null $serial_no 物品的序列号
 * @property string|null $exception_code 任务发生的异常
 * @property string|null $exception_reason 任务的异常原因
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
 * @property string|null $stocktake_item_id 清点批次物品ID
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\Models\RobotPutawayJob|null $job
 * @property-read Model|\Eloquent $order
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 */
class RobotPutawayJobTask extends Model implements Auditable
{
    use SoftDeletes;
    use StateMachine;
    use AuditableTrait;
    use HasSnowflakePrimary;

    public const STATE_CREATED = 'CREATED';
    public const STATE_ACCEPT = 'ACCEPT';
    public const STATE_PROCESSING = 'PROCESSING';
    public const STATE_COMPLETED = 'COMPLETED';
    public const STATE_FAILED = 'FAILED';
    public const STATE_CANCELED = 'CANCELED';
    public const STATE_REJECT = 'REJECT';


    public const TASK_TYPE_PUT = 'PUT';
    public const TASK_TYPE_PUTDROP = 'PUTDROP';


    protected $fillable = [
        'job_id',
        'warehouse_id',
        'container_id',
        'storage_area',
        'user_id',
        'bin_id',
        'commodity_id',
        'stocktake_item_id',
        'inner_license_plate',
        'orderable_id',
        'order_sn',
        'orderable_type',
        'cust_owner',
        'site_id',
        'task_qty',
        'task_type',
        'task_location',
        'item_no',
        'item_upc',
        'item_length',
        'item_width',
        'item_height',
        'item_weight',
        'item_image_url',
        'custom_1',
        'custom_2',
        'custom_3',
        'custom_4',
        'custom_5',
        'custom_6',
        'custom_7',
        'custom_8',
        'custom_9',
        'custom_10',
    ];

    public static function getStateLists()
    {
        return [
            self::STATE_CREATED,
            self::STATE_ACCEPT,
            self::STATE_PROCESSING,
            self::STATE_COMPLETED,
            self::STATE_FAILED,
            self::STATE_REJECT,
            self::STATE_CANCELED
        ];
    }

    public static function getTaskTypes()
    {
        return [
            self::TASK_TYPE_PUT,
            self::TASK_TYPE_PUTDROP,
        ];
    }

    public static function getStockingState()
    {
        return [
            self::STATE_CREATED,
            self::STATE_ACCEPT,
            self::STATE_PROCESSING,
        ];
    }

    /**
     * Locus 完成执行上架
     */
    public static function taskPutted($taskData)
    {
        $task = self::find($taskData['JobTaskId']);
        if ($task) {
            $task->task_type = $taskData['TaskType'];
            $task->exec_qty = $taskData['ExecQty'];
            $task->exec_user = $taskData['ExecUser'];
            $task->exec_date = $taskData['ExecDate'];
            $task->exec_robot = $taskData['ExecRobot'];
            // 子任务异常信息
            if (isset($taskData['ExceptionCode']) || isset($taskData['ExceptionReason'])) {
                $task->exception_code = $taskData['ExceptionCode'] ?? '';
                $task->exception_reason = $taskData['ExceptionReason'] ?? '';
            }
            if ($task->task_qty != $taskData['ExecQty']) {
                NotifyServer::sendInfo("RobotPutaway任务上架数量与实际上架数量不符,任务ID:{$task->id},订单号:{$task->order_sn},计划上架数量:{$task->task_qty},实际上架数量:{$taskData['ExecQty']}", [
                    Feishu::TAG_ROBOT,
                ], Feishu::LEVEL_WARN);
            }
            // 实际执行数量为0，子任务失败
            if ($taskData['ExecQty'] < 1) {
                $task->runEvent('fail');
            } else {
                $task->runEvent('complete');
            }
        }
    }

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $states = self::getStateLists();
        $events = [
            [
                'name' => 'accept' ,
                'from' => self::STATE_CREATED,
                'to' => self::STATE_ACCEPT,
            ],
            [
                'name' => 'process',
                'from' => self::STATE_ACCEPT,
                'to' => self::STATE_PROCESSING,
            ],
            [
                'name' => 'complete',
                'from' => self::STATE_PROCESSING,
                'to' => self::STATE_COMPLETED,
            ],
            [
                'name' => 'reject',
                'from' => self::STATE_CREATED,
                'to' => self::STATE_REJECT,
            ],
            [
                'name' => 'fail',
                'from' => [self::STATE_PROCESSING,self::STATE_ACCEPT,self::STATE_CREATED],
                'to' => self::STATE_FAILED,
            ],
            [
                'name' => 'cancel' ,
                'from' => [self::STATE_PROCESSING,self::STATE_ACCEPT,self::STATE_CREATED],
                'to' => self::STATE_CANCELED,
            ],
        ];
        $this->createMachine($states, self::STATE_CREATED, $events);
    }

    public function updateTask()
    {
        $service = new RobotPutawayService();
        return $service->updateEvent($this);
    }

    public function job()
    {
        return $this->belongsTo(RobotPutawayJob::class, 'job_id');
    }
    public function order()
    {
        return $this->morphTo('orderable');
    }
    public function warehouseStorage()
    {
        // 包含大宗和小包储位
        return WarehouseStorage::where('container_id', $this->container_id)
        ->where('storage_area', $this->storage_area)
        ->where('warehouse_id', $this->warehouse_id)
        ->first();
    }

    /**
     * @desc 机器人保存图片地址时候自动转换为oss相对路径 这里取的是商品的图片 会有一个问题商品图片更新的时候这里的图片地址不会更新
     * @param $itemImageUrl
     * @return void
     */
    public function setItemImageUrlAttribute($itemImageUrl): void
    {
        $this->attributes['item_image_url'] = Helper::ossPath($itemImageUrl);
    }


    /**
     * @desc 机器人获取商品图片地址
     * @param $itemImageUrl
     * @return string|null
     */
    public function getItemImageUrlAttribute($itemImageUrl): ?string
    {
        return Helper::ossUrl($itemImageUrl);
    }
}
