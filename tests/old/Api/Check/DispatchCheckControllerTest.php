<?php

namespace Tests\old\Api\Check;

use Tests\old\FeatureTestCase;

class DispatchCheckControllerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
    }

    /**
     * @group DispatchCheck
     * 测试dispatch请求主服务检查订单是否存在
     */
    public function testOrderExits()
    {
        $data = [
            'temu' => [
                'CW01250619877733004804059136' => [
                    'requestId'    => 12681160,
                    'batchOrderNo' => 'CW012506198777330048040591316',
                    'checkSuccess' => 'success',
                ],
                'CW01250619877733211561537536' => [
                    'requestId'    => 12681801,
                    'batchOrderNo' => 'CW01250619877733211561537536',
                    'checkSuccess' => 'success',
                ],
                'CW01250619877733237629874176' => [
                    'requestId'    => 12681856,
                    'batchOrderNo' => 'CW01250619877733237629874176',
                    'checkSuccess' => 'success',
                ],
            ],
            'v3'   => [
                'O8377325061900013' => [
                    'requestId'    => 12684742,
                    'checkSuccess' => 'success',
                    'orderId'      => 'O83773250619002013',
                ],
                'O8281825061900003' => [
                    'requestId'    => 12685286,
                    'checkSuccess' => 'success',
                    'orderId'      => 'O8281825061900003',
                ],
                'O8358725061900010' => [
                    'requestId'    => 12685641,
                    'checkSuccess' => 'success',
                    'orderId'      => 'O8358725061900010',
                ],
            ],
        ];

        $this->postJson(route('dispatch.check.order.exists'), $data, ['Authorization' => 'Bearer ' . config('check.tokens.dispatch_check_token')])
            ->assertStatus(200)
            ->assertJsonStructure([
                'temu' => [
                    '*' => ['requestId', 'batchOrderNo', 'checkSuccess']
                ],
                'v3'   => [
                    '*' => ['requestId', 'orderId', 'checkSuccess']
                ]
            ]);
    }
}
