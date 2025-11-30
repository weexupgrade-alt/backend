<?php

namespace Tests\Feature\Console\Commands\Manuals\SfExpress;

use App\Models\SfExpress\SfPushErrorLog;
use App\Models\SfExpress\SfPushSuccessLog;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class SfRePushErrorRequestTest extends FeatureTestCase
{
    /**
     * @test 缺少 pushId 参数
     */
    public function testHandleWhenMissingPushId(): void
    {
        Http::fake();
        Artisan::call('manuals:sf:re-push-error-request');
        // 未传 pushId，不应发生任何外部请求，也不会写入成功日志
        Http::assertNothingSent();
        $this->assertFalse(
            SfPushSuccessLog::query()->exists(),
            '缺少 pushId 时不应写入成功日志'
        );
    }

    /**
     * @test pushId 不存在
     */
    public function testHandleWhenPushIdNotFound(): void
    {
        $pushId = 'TEST_PUSH_ID_NOT_EXISTS';
        Http::fake();
        Artisan::call('manuals:sf:re-push-error-request', [
            '--pushId' => $pushId,
        ]);
        // pushId 不存在时，不应发生任何外部请求，也不会写入成功日志
        Http::assertNothingSent();
        $this->assertFalse(
            SfPushSuccessLog::query()->exists(),
            'pushId 不存在时不应写入成功日志'
        );
    }

    /**
     * @test XML 协议返回 OK 时写入成功日志
     */
    public function testHandleWhenXmlProtocolSuccess(): void
    {
        // 选择一个 XML 协议的 push_type
        $pushType = config('sf_express.common_service.customer-label-order-detail-push.push_type');

        // 使用开发环境地址，避免 testing 环境下 host 为空导致 URL 非法
        config(['sf_express.env' => 'develop']);

        $pushId = 'PID-XML-' . uniqid();
        $append = [
            'user_id'         => 80000,
            'sf_company_code' => 'ZMT',
            'marker'          => 'xml-case-1',
        ];

        /** @var SfPushErrorLog $err */
        SfPushErrorLog::create([
            'user_id'         => $append['user_id'],
            'sf_company_code' => $append['sf_company_code'],
            'push_type'       => $pushType,
            'host'            => 'https://fake-host/xml',
            'origin_host'     => 'https://fake-origin/xml',
            'append'          => $append,
            'request'         => [
                'logistics_interface' => '<Request></Request>',
            ],
            'response'        => [],
            'push_id'         => $pushId,
            'level'           => 'error',
            'state'           => SfPushErrorLog::STATE_UNTREATED,
            'retry_times'     => 0,
        ]);

        // 模拟顺丰返回 XML OK
        $xml = '<Response><Head>OK</Head></Response>';
        Http::fake([
            '*' => Http::response($xml, 200, ['Content-Type' => 'application/xml'])
        ]);

        ob_start();
        Artisan::call('manuals:sf:re-push-error-request', [
            '--pushId' => $pushId,
        ]);
        ob_end_clean();

        $this->assertTrue(
            SfPushSuccessLog::query()
                ->where('push_type', $pushType)
                ->where('append->marker', 'xml-case-1')
                ->exists(),
            '应写入一条顺丰推送成功日志(XML)'
        );
    }

    /**
     * @test JSON 协议返回 A1000 且 code=1 时写入成功日志
     */
    public function testHandleWhenJsonProtocolSuccess(): void
    {
        $pushType = 'customer-label-order-system-rollback'; // 映射为 JSON 协议
        // 使用开发环境地址，避免 testing 环境下 host 为空导致 URL 非法
        config(['sf_express.env' => 'develop']);
        $pushId = 'PID-JSON-' . uniqid();
        $append = [
            'user_id'         => 80000,
            'sf_company_code' => 'ZMT',
            'marker'          => 'json-case-1',
        ];

        SfPushErrorLog::create([
            'user_id'         => $append['user_id'],
            'sf_company_code' => $append['sf_company_code'],
            'push_type'       => $pushType,
            'host'            => 'https://fake-host/json',
            'origin_host'     => 'https://fake-origin/json',
            'append'          => $append,
            'request'         => ['foo' => 'bar'],
            'response'        => [],
            'push_id'         => $pushId,
            'level'           => 'error',
            'state'           => SfPushErrorLog::STATE_UNTREATED,
            'retry_times'     => 0,
        ]);

        Http::fake([
            '*' => Http::response([
                'apiResultCode' => 'A1000',
                'apiResultData' => ['code' => 1],
            ], 200, ['Content-Type' => 'application/json'])
        ]);

        ob_start();
        Artisan::call('manuals:sf:re-push-error-request', [
            '--pushId' => $pushId,
        ]);
        ob_end_clean();

        $this->assertTrue(
            SfPushSuccessLog::query()
                ->where('push_type', $pushType)
                ->where('append->marker', 'json-case-1')
                ->exists(),
            '应写入一条顺丰推送成功日志(JSON)'
        );
    }
}
// @codingStandardsIgnoreEnd

