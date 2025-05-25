<?php

namespace App\Traits;

use App\ChannelsConfig;
use App\Helper;
use App\Services\Business\ShippingChannels\Factories\ShippingChannelFactory;
use App\Services\Internal\Notify\Feishu;
use App\Setting;
use App\ShippingOldChannel;
use Illuminate\Support\Facades\Auth;
use Throwable;

trait ShippingChannelComparator
{
    public function __call($method, $arguments)
    {
        // 执行新版方法 202505 新旧渠道切换，现在这个是新版
        $oldResult = call_user_func_array([parent::class, $method], $arguments);

        try {
            // 获取渠道类
            $oldChannel = get_class($this);
            // ------------------------------ 获取旧渠道的配置 start
            // 取数据库配置
            $key = $this->attributes['key']
                ??
                ChannelsConfig::query()->where('name', $this->attributes['name'])->value('key');
            $warehouseId = $this->attributes['warehouse_id'] ?? null;
            // 获取渠道的配置信息
            $channelsConfig = config('shipping.channels');
            $channelConfig = $channelsConfig[$key];
            $channelConfig['key'] = $key;
            // 获取当前用户 id
            $userId = auth('admin')->user() ? true : Auth::guard('web')->id();
            // 获取数据库配置
            $dbConfig = Setting::get(Setting::SHPPING_CHANNEL_CONFIG_PREFIX . $key);
            $dbConfig = $dbConfig ?: [];
            // 获取面板配置
            $panelConfig = [];
            if ($userId && $warehouseId) {
                $service = app('user_panel');
                $panelConfig = $service->getVendorConfig($userId, $warehouseId, $key) ?: [];
                $panelConfig = collect($panelConfig)->filter()->all();
            }
            // 合并配置
            $finalConfig = collect($channelConfig);
            $attributes = $finalConfig->replaceRecursive($dbConfig)->replaceRecursive($panelConfig)->toArray();
            // 只保留「通用参数」和「已启用参数」
            $attributes = array_intersect_key($attributes, array_flip(array_merge(
                ShippingOldChannel::COMMON_PARAMETERS,
                $attributes['enabled_parameters']
            )));
            // 记录仓库 id
            $attributes['warehouse_id'] = $warehouseId;
            // 使用工厂类创建渠道实例
            $channel = ShippingChannelFactory::createOldChannel($key);
            // 将配置应用到渠道对象
            $channel->applyConfig($attributes);
            // ------------------------------ 获取旧渠道的配置 end

            // 202505 新旧渠道切换，现在这个是旧版返回
            $newResult = call_user_func_array([$channel, $method], $arguments);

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
                    "新版渠道: `$oldChannel`\n" .
                    "旧版渠道: `$key`\n" .
                    "调用方法: `$method`\n" .
                    "旧版结果: " . json_encode($oldResult, JSON_UNESCAPED_UNICODE) . "\n" .
                    "新版结果: " . json_encode($newResult, JSON_UNESCAPED_UNICODE) . "\n";
                Feishu::sendNotifyText(
                    $error,
                    Feishu::LEVEL_WARN,
                    [
                        Feishu::TAG_ASYNC,
                    ]
                );
                // 记录原渠道的参数
                $error .= "调用堆栈:\n" . implode("\n", $traceLog) . "\n" .
                    "原渠道参数：" . json_encode($this->toArray());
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
                "渠道: `$oldChannel`\n" . /** @phpstan-ignore-line */
                "方法: `$method`\n" .
                "异常信息: `" . $e->getMessage() . "`\n";

            Feishu::sendNotifyText(
                $error,
                Feishu::LEVEL_WARN,
                [
                    Feishu::TAG_ASYNC,
                ]
            );

            $error .= "调用堆栈:\n" . implode("\n", $traceLog);
            Helper::writeLog('channel_abstraction_verification', $error);
        }

        // 返回旧版的结果
        return $oldResult;
    }
}
