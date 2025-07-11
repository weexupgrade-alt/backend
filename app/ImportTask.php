<?php

namespace App;

use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\ImportTaskJob;
use App\Services\Business\TaskHandlers\CheckParamsInterface;
use App\Services\Business\TaskHandlers\HandlerDecorator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * App\ImportTask
 *
 * @property string $id
 * @property int $status 状态 0-未开始 1-已开始 2-处理完成
 * @property string $file_path 处理文件路径
 * @property string $type 任务类型
 * @property string|null $terminate_message 任务终止消息
 * @property string|null $started_at 开始时间
 * @property string|null $ended_at 结束时间
 * @property array|null $params 任务参数
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property array|null $progress
 * @property \Illuminate\Support\Carbon|null $deleted_at
 */
class ImportTask extends Model
{
    use SoftDeletes;

    public $incrementing = false;

    protected $casts = [
        'params' => 'array',
        'progress' => 'array'
    ];

    public const STATUS_DNS = 0;
    public const STATUS_PROCESSING = 1;
    public const STATUS_TERMINATED = 2;

    protected static function boot()
    {
        parent::boot();

        static::creating(function (ImportTask $task) {
            $task->{$task->getKeyName()} = (string) Str::uuid();
            $task->status = static::STATUS_DNS;

            // 验证参数
            $className = $task->getHandlerClassName();
            $handler = new $className();
            if ($handler instanceof CheckParamsInterface) {
                call_user_func($className . '::checkParams', $task->params);
            }
        });

        static::created(function (ImportTask $task) {
            dispatch(new ImportTaskJob($task->id));
        });
    }

    public function getKeyType()
    {
        return "string";
    }

    /**
     * 执行任务
     * @throws LogicException
     */
    public function handle()
    {
        $handleClassName = $this->getHandlerClassName();
        (new HandlerDecorator(new $handleClassName()))->handle($this);
    }

    protected function getHandlerClassName()
    {
        $className = "\\App\\Services\\TaskHandlers\\" . $this->type . "Handler";

        if (!class_exists($className)) {
            throw new LogicException(Helper::trans('import-task.get-handler-class-name.unsupported-task-type', ['type' => $this->type]));
        }

        return $className;
    }

    public function getFilePath()
    {
        return storage_path('app/' . $this->file_path);
    }
}
