<?php

namespace Tests\Unit\Services;

use App\Services\AliLog;
use App\Services\UserPanel\UserPanelService;
use GuzzleHttp\Psr7\Response;
use PayPal\Api\Payment;
use Tests\TestCase;
use Zipto\AliyunLogSdk\Client;
use Zipto\AliyunLogSdk\ProtoBuf\Log;

class PayPalTest extends TestCase
{
    public function testGetPaymentFromContainer()
    {
        $payment = app('PaypalPayment');
        $this->assertInstanceOf(Payment::class, $payment);
    }

    public function testPaypalPaymentFromPaymentId()
    {
        // 断言会抛出异常
        $this->expectException(\InvalidArgumentException::class);
        app('PaypalPaymentFromPaymentId', []);

        $this->expectException(\InvalidArgumentException::class);
        app('PaypalPaymentFromPaymentId', [1]);

        // note: PaypalPaymentFromPaymentId 需要两个参数，前面验证了传递参数不够，会抛出异常
        // 但如果传满2个参数，会触发调用 paypal 的请求，得到 404 , 这里跳过验证。
    }
}
