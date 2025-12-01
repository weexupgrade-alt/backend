<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\MigrationLabelImageUrlLogs
 *
 * @property int $id
 * @property int $object_id 改动对应项目的oss id，出库单这里是订单id， 异步任务表存的是异步任务表id
 * @property string|null $order_id 订单编号，异步任务这里为null
 * @property int|null $box_id 出库单箱子id，不是从箱子内改的label oss 的话，此处为null
 * @property string $type 操作类型，box,order,backend_task
 * @property string $old_label_image_url 旧的label图片oss url
 * @property string $new_label_image_url 新的label图片oss url
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 */

class MigrationLabelImageUrlLogs extends Model
{
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $table = 'migration_label_image_url_logs';

    protected $fillable = [
        'object_id',
        'order_id',
        'box_id',
        'type',
        'old_label_image_url',
        'new_label_image_url',
    ];
}
