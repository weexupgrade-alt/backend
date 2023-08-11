<?php

namespace Tests\Feature\Home;

use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Notify\NotifyServer;
use App\Warehouse;
use Illuminate\Support\Facades\Http;
use PayPal\Api\Payment;
use PayPal\Exception\PayPalConnectionException;
use Tests\FeatureTestCase;

/**
 *
 */
class OnlineChargeControllerTest extends FeatureTestCase
{
    public function testPaypalSuccess()
    {
        $response = $this->hostUserLoginBefore()->post(
            route('home.online-charge.create'),
            ['amount' => 100, 'payment' => 'paypal', 'currency' => Warehouse::CURRENCY_USD]
        );
        $response->assertStatus(302);
    }

    /**
     * 测试请求 paypal 异常
     */
    public function testRequestPaypalPaymentException()
    {
        $this->withoutExceptionHandling();

        $this->mock('PaypalPayment', function ($mock) {
            $mock->shouldReceive('setPayer')->withAnyArgs()->andReturnSelf();
            $mock->shouldReceive('setIntent')->withAnyArgs()->andReturnSelf();
            $mock->shouldReceive('setRedirectUrls')->withAnyArgs()->andReturnSelf();
            $mock->shouldReceive('setTransactions')->withAnyArgs()->andReturnSelf();
            $mock->shouldReceive('getApprovalLink')->withAnyArgs();
            $mock->shouldReceive('create')->andThrow(new PayPalConnectionException('url', 'Connection error', 500));
        });

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('PayPalConnectionException Connection error');

        $response = $this->hostUserLoginBefore()->post(
            route('home.online-charge.create'),
            ['amount' => 100, 'payment' => 'paypal', 'currency' => Warehouse::CURRENCY_USD]
        );
        $response->assertStatus(500);
        // 断言有日志记录
        $storage_path = storage_path('logs/paypal.log');
        $this->assertFileExists($storage_path);
        // 断言 日志有 data 和 message ,和 Connection error
        $log = file_get_contents($storage_path);
        $this->assertStringContainsString("data", $log);
        $this->assertStringContainsString("message", $log);
        $this->assertStringContainsString("Connection error", $log);
    }


    /**
     * 测试 paypal 回调异常
     */
    public function testCallbackPaypalPaymentException()
    {
        $this->withoutExceptionHandling();
        // 先清空日志
        $storage_path = storage_path('logs/paypal.log');
        file_put_contents($storage_path, "");

        $payment = \Mockery::mock('PaypalPaymentFromPaymentId');
        $payment->shouldReceive('execute')->andThrow(new PayPalConnectionException('url', 'Connection error', 500));

        // note: 必须在这里把 payment 出来的 payment 对象放到容器中
        // 否则，当正常生成 payment 对象时，就会去请求 paypal 接口，获得404错误
        $this->app->bind('PaypalPaymentFromPaymentId', function () use ($payment) {
            return $payment;
        });

        $this->hostUserLoginBefore()->get(route('home.online-charge.paypal-callback', [
            'paymentId' => "EC-6AN42713MW579040T", 'PayerID' => 2, 'u' => 3
        ]));
        // 断言 日志有 data 和 message ,和 Connection error
        $log = file_get_contents($storage_path);
        $this->assertStringContainsString("data", $log);
        $this->assertStringContainsString("message", $log);
        $this->assertStringContainsString("Connection error", $log);
    }
}
