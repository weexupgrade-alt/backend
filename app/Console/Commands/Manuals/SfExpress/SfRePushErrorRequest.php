<?php

namespace App\Console\Commands\Manuals\SfExpress;

use App\Exceptions\LogicException;
use App\Jobs\SfExpress\Http\SfHttp;
use App\Jobs\SfExpress\Log\SfLogService;
use App\Models\SfExpress\SfPushErrorLog;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

// @codingStandardsIgnoreStart
class SfRePushErrorRequest extends Command
{
    use SfHttp;
    use SfLogService;

    protected $signature = 'manuals:sf:re-push-error-request {--pushId=}';

    protected $description = '顺丰-根据错误的pushId来进行重试';

    /**
     * @throws LogicException
     */
    public function handle(): void
    {
        $pushId = $this->option('pushId');
        if (empty($pushId)) {
            $this->error('请传入正确的：pushId');
            return;
        }

        // 获取错误日志
        $sfErrLog = SfPushErrorLog::query()->where('push_id', $pushId)->first();

        if (!$sfErrLog) {
            $this->error('pushId:' . $pushId . '；对应错误不存在');
            return;
        }

        // 获取host信息
        $hostArr = $this->getHost($this->getUriByPushType($sfErrLog->push_type));
        $host = $hostArr['host'];
        $sgHost = $hostArr['sg_host'];

        // 拿到请求body
        $requestBody = $sfErrLog->request;

        // 获取请求协议
        $protocol = $this->getRequestProtocolByPushType($sfErrLog->push_type);

        if ($protocol === 'xml') {
            $response = Http::timeout(20)
                ->retry(3, 1000)
                ->asForm()
                ->post($host, $requestBody);

            // 这里只做单条推送所以返回也是单条
            $res = SfTools::xmlToArray($response->body());
            print_r($res);
            $head = $res['Response']['Head'] ?? '';
            if ($head === 'OK' || $head === 'PART') {
                $this->logSuccess($response, $requestBody, $sfErrLog->append, $sfErrLog->push_type, $host, $sgHost);
            }
        } else {
            $response = Http::timeout(20)
                ->retry(3, 1000)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                ])
                ->post($host, $requestBody);

            $res = $response->json();
            print_r($res);
            if ($res['apiResultCode'] == 'A1000' && $res['apiResultData']['code'] == 1) {
                $this->logSuccess($response, $requestBody, $sfErrLog->append, $sfErrLog->push_type, $host, $sgHost, 'json');
            }
        }
    }

    /**
     * 根据push_type获取对应的请求uri
     *
     * @param  string  $push_type
     *
     * @return string
     */
    private function getUriByPushType(string $push_type): string
    {
        $uriMap = [
            'customer-label-order-system-rollback'                                           => config('sf_express.common_service.customer-label-order-delete-status.uri'),
            'sf-customer-label-order-confirm-fail'                                           => config('sf_express.common_service.customer-label-order-delete-status.uri'),
            'sf-customer-label-order-admin-delete-status'                                    => config('sf_express.common_service.customer-label-order-delete-status.uri'),
            config('sf_express.common_service.customer-label-order-detail-push.push_type')   => config('sf_express.common_service.customer-label-order-detail-push.uri'),
            config('sf_express.common_service.customer-label-order-status-change.push_type') => config('sf_express.common_service.customer-label-order-status-change.uri'),
            config('sf_express.common_service.sf-inbound-order-detail-push.push_type')       => config('sf_express.common_service.sf-inbound-order-detail-push.uri'),
            config('sf_express.common_service.inbound-order-status-change.push_type')        => config('sf_express.common_service.inbound-order-status-change.uri'),
            config('sf_express.common_service.sf-inventory-change-push.push_type')           => config('sf_express.common_service.sf-inventory-change-push.uri'),
            config('sf_express.common_service.sku-change-info-push.push_type')               => config('sf_express.common_service.sku-change-info-push.uri')


        ];
        if (!isset($uriMap[$push_type])) {
            $this->error('push_type:' . $push_type . '未配置对应的请求uri, 请检查代码');
            return '';
        }

        return $uriMap[$push_type];
    }

    /**
     * 根据push_type获取对应的请求协议
     *
     * @param  string  $push_type
     *
     * @return string
     */
    private function getRequestProtocolByPushType(string $push_type): string
    {
        $protocolMap = [
            'customer-label-order-system-rollback'                                           => 'json',
            'sf-customer-label-order-confirm-fail'                                           => 'json',
            'sf-customer-label-order-admin-delete-status'                                    => 'json',
            config('sf_express.common_service.customer-label-order-detail-push.push_type')   => 'xml',
            config('sf_express.common_service.customer-label-order-status-change.push_type') => 'xml',
            config('sf_express.common_service.sf-inbound-order-detail-push.push_type')       => 'xml',
            config('sf_express.common_service.inbound-order-status-change.push_type')        => 'xml',
            config('sf_express.common_service.sf-inventory-change-push.push_type')           => 'xml',
            config('sf_express.common_service.sku-change-info-push.push_type')               => 'xml',
        ];

        if (!isset($protocolMap[$push_type])) {
            $this->error('push_type:' . $push_type . '未配置对应的请求协议, 请检查代码');
            return '';
        }

        return $protocolMap[$push_type];
    }
}
// @codingStandardsIgnoreEnd

