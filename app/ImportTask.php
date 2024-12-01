<?php

namespace App;

use App\Exceptions\LogicException;
use App\Jobs\ImportTaskJob;
use App\Services\TaskHandlers\BaseHandler;
use App\Services\TaskHandlers\CheckParamsInterface;
use App\Services\TaskHandlers\HandlerDecorator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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
            throw new LogicException("{$this->type} 不支持的任务类型");
        }

        return $className;
    }

    public function getFilePath()
    {
        return storage_path('app/' . $this->file_path);
    }
}
