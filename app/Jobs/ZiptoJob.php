<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Internal\Notify\Feishu;
use Throwable;

abstract class ZiptoJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout;
    public int $tries;
    public array|int $backoff;

    /**
     * 校验异步任务配置合法性
     */
    protected function assertJobConfigValid(): void
    {
        // @codingStandardsIgnoreStart
        if ($this->timeout <= 0) {
            throw new LogicException(static::class . " 的 \$timeout 必须是正整数");
        }

        if ($this->tries <= 0) {
            throw new LogicException(static::class . " 的 \$tries 必须是正整数");
        }

        if (is_int($this->backoff) && $this->backoff <= 0) {
            throw new LogicException(static::class . " 的 \$backoff 整数值必须大于 0");
        }

        if (is_array($this->backoff) && empty($this->backoff)) {
            throw new LogicException(static::class . " 的 \$backoff 数组不能为空");
        }
        // @codingStandardsIgnoreEnd
    }

    /**
     * 任务具体处理逻辑
     */
    abstract protected function process(): void;
    /**
     * 任务名称
     */
    abstract public function getJobName(): string;
    /**
     * 子类必须实现验证逻辑
     * @throws \Exception 校验失败直接抛异常
     */
    abstract protected function validate(): void;

    /**
     * 任务执行入口
     */
    final public function handle(): void
    {
        // 验证配置合法性
        $this->assertJobConfigValid();

        try {
            $this->validate();
        } catch (\Throwable $e) {
            $this->onInvalid($e);
            // 任务校验失败时，不触发重试
            return;
        }

        // 开始处理
        $this->beforeHandleInternal();

        try {
            $this->process();
        } catch (\Throwable $e) {
            $this->onFailure($e);
            throw $e;
        }

        $this->afterHandleInternal();
    }

    /**
     * 内部日志：开始/结束
     */
    private function beforeHandleInternal(): void
    {
        $this->writeLog('Job Start', null);
        // 这里选择不捕获异常，因为 beforeHandle 会异常后续任务进行
        $this->beforeHandle(); // 钩子
    }

    private function afterHandleInternal(): void
    {
        try {
            $this->afterHandle(); // 钩子
            $this->writeLog('Job End', null);
        } catch (\Throwable $exception) {
            // 记录异常，不阻塞任务执行
            $this->writeLog('AfterHandle Hook Error', $exception);
            // 调用子类的失败通知方法
            $this->handleFailureNotification($exception, false);
        }
    }

     /**
     * 前置处理钩子
     *
     * 适用场景：
     * - 资源准备（获取锁、设置环境变量）
     * - 调试日志记录
     * - 非核心的预处理
     *
     * 注意：
     * - 不要在这里执行核心业务逻辑
     * - 异常会导致任务失败
     * - 尽量保持轻量级
     */
    protected function beforeHandle(): void
    {
    }

    /**
     * 后置处理钩子
     *
     * 适用场景：
     * - 资源清理（释放锁、关闭连接）
     * - 非核心的后处理
     * - 成功通知发送
     *
     * 注意：
     * - 不要在这里执行核心业务逻辑
     * - 异常不会影响任务成功状态，但会记录日志
     * - 尽量保持轻量级和幂等性
     */
    protected function afterHandle(): void
    {
    }


    /**
     * 校验失败
     */
    protected function onInvalid(\Throwable $exception): void
    {
        $this->writeLog('Job Invalid', $exception);
        // 调用子类的校验失败通知方法
        $this->handleInvalidNotification($exception);
    }
    /**
     * 失败处理
     */
    protected function onFailure(\Throwable $exception): void
    {
        $this->writeLog('Job Failed', $exception);
        // 调用子类的失败通知方法
        $this->handleFailureNotification($exception, false);
    }

    /**
     * 任务彻底失败时触发
     */
    public function failed(\Throwable $exception): void
    {
        $this->writeLog('Job Final Failed', $exception);
        // 调用子类的失败通知方法
        $this->handleFailureNotification($exception, true);
    }

    /**
     * 处理校验失败通知 - 子类可以重写此方法
     */
    protected function handleInvalidNotification(\Throwable $exception): void
    {
        // 默认实现：不发送任何通知
    }

    /**
     * 处理失败通知 - 子类可以重写此方法
     *
     * @param \Throwable $exception 异常信息
     * @param bool $isFinalFailure 是否是最终失败
     */
    protected function handleFailureNotification(\Throwable $exception, bool $isFinalFailure): void
    {
        // 默认实现：不发送任何通知
    }

    /**
     * 发送飞书通知
     */
    final protected function sendFailureNotification($msg, $level = Feishu::LEVEL_INFO, $tag = []): void
    {
        Feishu::sendNotifyText($msg, $level, $tag);
    }

    final protected function writeLog(string $message, ?Throwable $exception = null): void
    {
        try {
            // 记录任务上下文与日志
            $log = [
                'message' => $message,
                'job' => $this->getJobContext(),
                'error' => $exception?->getMessage(),
                'trace' => $exception?->getTraceAsString(),
            ];
            Helper::writeLog('zipto_job', json_encode($log, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
        } catch (\Throwable $exception) {
            // 日志记录失败时，调用失败通知方法
            $this->handleFailureNotification($exception, false);
        }
    }

    private function getJobContext(): array
    {
        return [
            'job' => $this->getJobName(),
            'attempts' => $this->attempts(),
            'queue' => $this->queue,
            'job_id' => $this->job->getJobId(),
        ];
    }
}
