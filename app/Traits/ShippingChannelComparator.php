<?php

namespace App\Traits;

use App\ChannelsConfig;
use App\Helper;
use App\Services\Notify\Feishu;
use App\ShippingNewChannel;
use Throwable;

use function AlibabaCloud\Client\json;

trait ShippingChannelComparator
{
    public function __call($method, $arguments)
    {
        // 执行旧版方法
        $oldResult = call_user_func_array([parent::class, $method], $arguments);

        try {
            // 获取渠道类
            $oldChannel = get_class($this);
            // 取数据库配置
            $newKey = ChannelsConfig::query()->where('name', $this->attributes['name'])->value('key');
            $newChannel = ShippingNewChannel::get($newKey);

            // 执行新版方法
            $newResult = call_user_func_array([$newChannel, $method], $arguments);
            if (is_array($oldResult) && is_array($newResult)) {
                unset($oldResult['extra_price_func']);
                ksort($oldResult);
                ksort($newResult);
            } elseif ($oldResult === 'true') { // 如果是 "true" 与 true 对比
                $oldResult = true;
            } elseif ($oldResult === 'false') { // 如果是 "true" 与 true 对比
                $oldResult = false;
            } elseif ($oldResult === null && $newResult === false) { // 如果是 null 与 false 对比
                $oldResult = false;
            }
            if (json_encode($oldResult, JSON_UNESCAPED_UNICODE) !== json_encode($newResult, JSON_UNESCAPED_UNICODE)) {
                // 记录详细调用 trace
                $traceInfo = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 5);
                $traceLog = array_map(function ($trace) {
                    return sprintf(
                        '%s%s%s(%s): %s',
                        $trace['file'] ?? '[internal]',
                        isset($trace['line']) ? ':' . $trace['line'] : '',
                        isset($trace['class']) ? ' ' . $trace['class'] . $trace['type'] : ' ',
                        $trace['function'] ?? 'unknown',  /** @phpstan-ignore-line */
                        json_encode($trace['args'] ?? [])
                    );
                }, $traceInfo);
                $error = "【渠道抽象方法对比器 - 结果不一致】\n" .
                    "旧版渠道: `$oldChannel`\n" .
                    "新版渠道: `$newKey`\n" .
                    "调用方法: `$method`\n" .
                    "旧版结果: " . json_encode($oldResult, JSON_UNESCAPED_UNICODE) . "\n" .
                    "新版结果: " . json_encode($newResult, JSON_UNESCAPED_UNICODE) . "\n" .
                    "调用堆栈:\n" . implode("\n", $traceLog);
                Feishu::sendNotifyText($error, Feishu::LEVEL_ERROR);
                // 记录原渠道的参数
                $error .= "原渠道参数：" . json_encode($this->toArray());
                Helper::writeLog('channel_abstraction_verification', $error);
            }
        } catch (Throwable $e) {
            $traceInfo = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 5);
            $traceLog = array_map(function ($trace) {
                return sprintf(
                    '%s%s%s(%s): %s',
                    $trace['file'] ?? '[internal]',
                    isset($trace['line']) ? ':' . $trace['line'] : '',
                    isset($trace['class']) ? ' ' . $trace['class'] . $trace['type'] : ' ',
                    $trace['function'] ?? 'unknown',  /** @phpstan-ignore-line */
                    json_encode($trace['args'] ?? [])
                );
            }, $traceInfo);

            $error = "【渠道抽象方法对比器 - 调用新版渠道时异常】\n" .
                "渠道: `$oldChannel`\n" .  /** @phpstan-ignore-line */
                "方法: `$method`\n" .
                "异常信息: `" . $e->getMessage() . "`\n" . $e->getTraceAsString() . "\n" .
                "调用堆栈:\n" . implode("\n", $traceLog);

            Helper::writeLog('channel_abstraction_verification', $error);
            Feishu::sendNotifyText($error, Feishu::LEVEL_ERROR);
        }

        // 返回旧版的结果
        return $oldResult;
    }
}
