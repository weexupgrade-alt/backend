<?php

namespace App\Models;

use App\AdminUser;
use App\Helper;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 *
 * @property-read MorphTo $orderable
 * @package App\Models
 */
class RobotOrderJobTask extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;
    use SoftDeletes;

    public const STATE_CREATED = 'CREATED';
    public const STATE_PROCESSING = 'PROCESSING';
    public const STATE_HOLD = 'HOLD';
    public const STATE_SORTED = 'SORTED'; // 已拣货
    public const STATE_SCANNED = 'SCANNED'; // 已扫描
    public const STATE_OUTBOUND = 'OUTBOUND'; // 已出库
    public const STATE_COMPLETED = 'COMPLETED';
    public const STATE_DELETED = 'DELETED';
    public const STATE_FAILED = 'FAILED';
    public const STATE_CANCELED = 'CANCELED';

    public const TASK_TYPE_PICK = 'PICK';
    public const TASK_TYPE_PACK = 'PACK';


    public const EXCEPTION_CODE_SHORT = 'SHORT';
    public const EXCEPTION_CODE_TOTEFULL = 'TOTEFULL';

    protected $fillable = [
        'job_id',
        'warehouse_id',
        'container_id',
        'storage_area',
        'user_id',
        'commodity_id',
        'orderable_id',
        'orderable_type',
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
        'execption_code',
        'execption_reason',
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
    ];
    protected $appends = [
        'scan_user_name', // 显示扫描管理员名字
    ];

    public static function boot()
    {
        parent::boot();

        self::creating(function ($model) {
            $model->order_task_id = $model->id;
        });

        self::deleting(function (RobotOrderJobTask $model) {
            // 将 task 更新已删除状态
            $model->state = self::STATE_DELETED;
            $model->save();
        });
    }

    public static function getStateLists()
    {
        return [
            self::STATE_CREATED,
            self::STATE_HOLD,
            self::STATE_PROCESSING,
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
     * 机器人拣货作业
     * @return BelongsTo
     */
    public function job()
    {
        return $this->belongsTo(RobotOrderJob::class, 'job_id');
    }

    /**
     * 机器人任务拣选列表
     * @return HasMany
     */
    public function picks()
    {
        return $this->hasMany(RobotOrderJobPicking::class, 'task_id')->withTrashed();
    }

    /**
     *
     * @return MorphTo
     */
    public function orderable()
    {
        return $this->morphTo()->withTrashed(); /** @phpstan-ignore-line */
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
     * @desc 保存图片地址时候自动转换为oss相对路径 这里取的是商品的图片 会有一个问题商品图片更新的时候这里的图片地址不会更新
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

    /**
     * 根据出库单标记拣货作业已出库
     * @param int $orderId
     * @param string $orderType
     * @return void
     */
    public static function orderOutbound(int $orderId, string $orderType)
    {
        $tasks = self::where('orderable_id', $orderId)->where('orderable_type', $orderType)->get();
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
     * @param string $orderType
     * @return void
     */
    public static function orderComplete(int $orderId, string $orderType)
    {
        $tasks = self::where('orderable_id', $orderId)->where('orderable_type', $orderType)->get();
        foreach ($tasks as $task) {
            $task->state = self::STATE_COMPLETED;
            $task->order_completed = true;
            $task->save();
            // 拣货作业检查是否都已完成
            $task->job->checkTaskCompleted();
        }
    }
}
