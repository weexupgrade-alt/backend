<?php

namespace App;

use App\Exceptions\LogicException;
use App\Jobs\ImportTaskJob;
use App\Services\TaskHandlers\BaseHandler;
use App\Services\TaskHandlers\CheckParamsInterface;
use App\Services\TaskHandlers\HandlerDecorator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use function foo\func;

/**
 * App\ImportTask
 *
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ImportTask newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ImportTask newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ImportTask query()
 * @mixin \Eloquent
 * @property string $id
 * @property int $status 状态 0-未开始 1-已开始 2-任务终止
 * @property string $file_path 处理文件路径
 * @property string $terminate_message 任务终止消息
 * @property string $started_at 开始时间
 * @property string $ended_at 结束时间
 * @property mixed $params 任务参数
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ImportTask whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ImportTask whereEndedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ImportTask whereFilePath($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ImportTask whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ImportTask whereParams($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ImportTask whereStartedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ImportTask whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ImportTask whereTerminateMessage($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ImportTask whereUpdatedAt($value)
 * @property string $type 任务类型
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ImportTask whereType($value)
 */
class ImportTask extends Model
{
    public $incrementing = false;

    protected $casts = [
        'params' => 'array',
        'progress' => 'array'
    ];

    const STATUS_DNS = 0;
    const STATUS_PROCESSING = 1;
    const STATUS_TERMINATED = 2;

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
                call_user_func($className .'::checkParams', $task->params);
            }
        });

        static::created(function(ImportTask $task) {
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
        $className = "\\App\\Services\\TaskHandlers\\" . $this->type ."Handler";

        if (!class_exists($className)) {
            throw new LogicException("{$this->type} 不支持的任务类型");
        }

        return $className;
    }

    public function getFilePath()
    {
        return storage_path('app/' . $this->file_path);
    }
}
