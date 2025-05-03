<?php

namespace App\Console\Commands\Manuals\Temu;

use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\Temu\TemuQueryPushErrorLog;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class RePushErrorRequest extends Command
{
    use TemuHttp;
    use LogService;

    protected $signature = 'manuals:temu:re-push-error-request {--pushId=}';

    protected $description = '根据错误的pushId来进行重试';

    public function handle()
    {
        $pushId = $this->option('pushId');
        if (empty($pushId)) {
            $this->error('请传入正确的：pushId');
            return;
        }
        $errLog = TemuQueryPushErrorLog::query()->where('push_id', $pushId)->first();
        if (!$errLog) {
            $this->error('pushId:' . $pushId . '；对应错误不存在');
            return;
        }

        $hostArr = $this->getHost();
        $host = $hostArr['host'];
        $temuHost = $hostArr['temu_host'];

        // 处理一下签名和时间戳
        $request = $errLog->request;
        unset($request['sign']);
        $request['timestamp'] = time();
        $request['sign'] = TemuTools::makeSign($request);

        // 开始进行重新推送
        $response = Http::timeout(3)
            ->retry(3, 100)
            ->withHeaders(['Content-Type' => 'application/json'])
            ->post($host, $request);

        $res = $response->json();

        // 打印输出出来，方便排查问题
        print_r($res);

        $empty_result_arr = [
            config('temu.common_uri.token-info-push'),
            config('temu.common_uri.outbound-order-info-push'),
            'bulk.' . config('temu.common_uri.outbound-order-info-push'),
        ];
        if (in_array($errLog->push_type, $empty_result_arr) && $res['success']) {
            // 如果请求失败 会抛出异常 不会执行下面的代码
            $logResponse = [
                'status' => $response->status(),
                'body' => $response->json()
            ];
            // 记录下成功推送日志
            $this->saveSuccessLog($request, $logResponse, $errLog->append, $errLog->push_type, $host, $temuHost);
        } elseif ($res['success'] && $res['result']['success']) {
            // 如果请求失败 会抛出异常 不会执行下面的代码
            $logResponse = [
                'status' => $response->status(),
                'body' => $response->json()
            ];
            // 记录下成功推送日志
            $this->saveSuccessLog($request, $logResponse, $errLog->append, $errLog->push_type, $host, $temuHost);
        }
    }
}
