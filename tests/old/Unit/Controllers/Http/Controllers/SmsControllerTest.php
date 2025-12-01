<?php

namespace Tests\old\Unit\Controllers\Http\Controllers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Tests\old\FeatureTestCase;

class SmsControllerTest extends FeatureTestCase
{
    /**
     * 发送短信 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testSendSmsSuccess()
    {
        $phones = [
            // 国内
            [
                'phone'         => '15619412013',
                'countryCode'   => '86',
                'type'          => 'register_code',
            ],
            [
                'phone'         => '15619412013',
                'countryCode'   => '86',
                'type'          => 'info_change_code',
            ],
            [
                'phone'         => '15619412013',
                'countryCode'   => '86',
                'type'          => 'pwd_change_code',
            ],

            // 国际
            [
                'phone'         => '3123637435',
                'countryCode'   => '1',
                'type'          => 'register_code',
            ],
            [
                'phone'         => '3123637435',
                'countryCode'   => '1',
                'type'          => 'info_change_code',
            ],
            [
                'phone'         => '3123637435',
                'countryCode'   => '1',
                'type'          => 'pwd_change_code',
            ],
        ];

        foreach ($phones as $phone) {
            $response = $this->post(
                route('sms.send-sms', $phone)
            );
            $res = \json_decode($response->getContent(), true);
            $this->assertEquals(1, $res['data']['status']);
        }
    }

    /**
     * 发送短信 - 失败
     * @test
     * @group Unit/Controllers
     */
    public function testSendSmsFail()
    {
        Config::set('sms.international_accesskey_id', 'sdfsdfsdf');
        Config::set('app.env', 'local');
        $response = $this->post(
            route('sms.send-sms', [
                'phone'         => '3123637352',
                'countryCode'   => '1',
                'type'          => 'pwd_change_code',
            ])
        );
        $response->assertStatus(422);
        $logContent = File::get(storage_path('logs/send_sms.log'));
        $this->assertStringContainsString(
            'code: 404, Specified access key is not found.',
            $logContent
        );
    }

    /**
     * 发送短信 - 太频繁
     * @test
     * @group Unit/Controllers
     */
    public function testSendTooManyFail()
    {
        Config::set('app.env', 'local');
        Cache::put('13123637352', ['phone' => '3123637352'], now()->addSeconds(60));
        $response = $this->post(
            route('sms.send-sms', [
                'phone'         => '3123637352',
                'countryCode'   => '1',
                'type'          => 'pwd_change_code',
            ])
        );
        $response->assertSee('请求过于频繁请稍后再试');
    }
}
