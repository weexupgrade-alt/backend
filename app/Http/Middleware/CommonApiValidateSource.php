<?php

namespace App\Http\Middleware;

use App\User;
use Closure;
use App\Helper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Redis;
use App\Services\Internal\Notify\Feishu;
use App\Http\Controllers\Traits\ResponseJSON;
use Illuminate\Support\Facades\Auth;

// @codingStandardsIgnoreStart
class CommonApiValidateSource
{
    use ResponseJSON;

    protected const REDIS_KEY_DATA = 'feishu:missing_signature:data';
    protected const REDIS_KEY_COUNT = 'feishu:missing_signature:count';
    protected const REDIS_LOCK_KEY = 'feishu:missing_signature:lock';
    protected const MAX_RECORDS = 100;
    protected const REQUEST_TIME_LIMIT = 60;

    public function handle(Request $request, Closure $next)
    {
        /** @var User|null $user */
        $user = Auth::guard('web')->user();
        if (!$user) {
            /** @var User|null $user */
            $user = \auth('admin')->user();
        }
        $userId = $user ? $user->id : '';
        /** @phpstan-ignore-next-line */
        $routeName = $request->route()->getName() ?? 'null';
        if (App::environment('testing')) {
            return $next($request);
        }
        $signature = $request->header('signature') ? $request->header('signature') : $request->input('signature');
        $forbidden = false;
        if ($signature) {
            $timestamp = ValidateSourceMiddleware::decryptString($signature);
            Helper::writeLog(
                'temp',
                'CommonApiValidateSource ' . $request->path() . " signature：" . $signature . " timestamp：" . $timestamp
            );
            if (
                $timestamp === false ||
                Carbon::now()->timestamp - $timestamp > self::REQUEST_TIME_LIMIT
            ) {
                $forbidden = true;
            }
        } else {
            $uri = $request->path();
            $method = $request->getMethod();
            $userAgent = $request->header('User-Agent', '');
            $params = $request->all();

            $paramsStr = json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $paramsStr = mb_strlen($paramsStr) > 100
                ? mb_substr($paramsStr, 0, 100) . '...'
                : $paramsStr;
            $userAgent = mb_strlen($userAgent) > 50
                ? mb_substr($userAgent, 0, 50) . '...'
                : $userAgent;

            // 如果不是 短信接口的话，则直接报警，现在只有短信接口报警最频繁。
            if ($uri !== 'sms/send-sms') {
                $msg = $this->buildImmediateMessage($method, $uri, $routeName, $userAgent, $paramsStr);
                Feishu::sendNotifyText($msg, Feishu::LEVEL_INFO, [
                    Feishu::TAG_SIGN,
                    Feishu::TAG_AUTH,
                    Feishu::TAG_ROUTE,
                ]);
                Helper::writeLog('temp', 'MissingSignatureImmediate ' . $msg);
            } else {
                // 除了报警之外的接口，推到redis里面，够100条进行一次推送。
                $this->collectToRedis($method, $uri, $routeName, $userAgent, $paramsStr);
            }

            $forbidden = true;
            $headersSignatureMissing = $this->responseHeadersSignatureMissing ?? [];
            if ($userId) {
                $headersSignatureMissing['X-Firewall-User-ID'] = $userId;
            }
        }
        return $forbidden
            ? $this->response(
                [],
                Helper::trans('auth.common.unauthenticated'),
                401,
                $headersSignatureMissing ?? []
            )
            : $next($request);
    }

    /**
     * 收集缺失签名的请求信息到 Redis，达到一定数量后统一发送通知
     * 使用分布式锁确保并发安全
     *
     * @param string $method HTTP 请求方法
     * @param string $uri 请求 URI
     * @param string $routeName 路由名称
     * @param string $userAgent User-Agent 头部信息
     * @param string $paramsStr 请求参数字符串
     * @return void
     */
    protected function collectToRedis($method, $uri, $routeName, $userAgent, $paramsStr)
    {
        // 构建记录数据
        $record = [
            'method' => $method,
            'uri' => $uri,
            'routeName' => $routeName,
            'userAgent' => $userAgent,
            'params' => $paramsStr,
            'createdAt' => date('Y-m-d H:i:s'),
        ];

        $redis = Redis::connection()->client();

        // 获取分布式锁，防止并发问题，设置超时时间为10秒
        if (!$redis->set(self::REDIS_LOCK_KEY, 1, 'NX', 'EX', 10)) {
            // 如果获取锁失败，直接返回，避免重复处理
            return;
        }

        try {
            // 将记录添加到列表头部
            $redis->lpush(self::REDIS_KEY_DATA, json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            // 限制列表长度，只保留最新的 MAX_RECORDS 条记录
            $redis->ltrim(self::REDIS_KEY_DATA, 0, self::MAX_RECORDS - 1);

            // 增加计数器
            $count = $redis->incr(self::REDIS_KEY_COUNT);

            // 如果达到最大记录数，则发送汇总通知并清空Redis数据
            if ($count >= self::MAX_RECORDS) {
                $this->sendSummaryAndClear($redis);
            }
        } finally {
            // 释放分布式锁，无论是否异常都要执行
            $redis->del(self::REDIS_LOCK_KEY);
        }
    }


    /**
     * 发送汇总通知并清除Redis中的数据
     * 从Redis获取所有缺失签名的记录，构建汇总消息发送飞书通知，
     * 并将相关日志写入系统，最后清空Redis中的统计数据
     *
     * @param mixed $redis Redis连接实例
     * @return void
     */
    protected function sendSummaryAndClear($redis)
    {
        $records = $redis->lrange(self::REDIS_KEY_DATA, 0, -1);

        if (empty($records)) {
            return;
        }

        $msg = $this->buildSummaryMessage($records);
        Feishu::sendNotifyText($msg, Feishu::LEVEL_INFO, [
            Feishu::TAG_SIGN,
            Feishu::TAG_AUTH,
            Feishu::TAG_ROUTE,
        ]);
        Helper::writeLog('temp', 'MissingSignatureSummary ' . $msg);

        $redis->del(self::REDIS_KEY_DATA);
        $redis->del(self::REDIS_KEY_COUNT);
    }

    protected function buildImmediateMessage($method, $uri, $routeName, $userAgent, $paramsStr)
    {
        return '🚨 公共路由未传签名告警（非SMS接口）' . PHP_EOL .
            "```json" . PHP_EOL .
            json_encode([
                'method' => $method,
                'uri' => $uri,
                'routeName' => $routeName,
                'userAgent' => $userAgent,
                'params' => $paramsStr,
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) .
            PHP_EOL . "```";
    }

    protected function buildSummaryMessage($records)
    {
        $totalCount = count($records);
        $date = date('Y-m-d H:i:s');

        $msg = "# 公共路由未传签名拦截记录（SMS接口）\n\n";
        $msg .= "**统计时间**：{$date}\n";
        $msg .= "**总拦截数**：{$totalCount}\n\n";

        $msg .= "### 详细记录\n\n";
        $msg .= "| Method | URI | User-Agent |\n";
        $msg .= "|--------|-----|------------|\n";

        foreach (array_reverse($records) as $record) {
            $data = json_decode($record, true);
            $msg .= "| {$data['method']} | {$data['uri']} | {$data['userAgent']} |\n";
        }

        return $msg;
    }
}
// @codingStandardsIgnoreEnd
