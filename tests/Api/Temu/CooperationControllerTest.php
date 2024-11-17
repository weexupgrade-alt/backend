<?php

namespace Tests\Api\Temu;

use App\Models\Temu\TemuCooperationTrace;
use App\Models\TemuSkuMap;
use App\Models\WarehouseShippingChannel;
use App\Services\Temu\Tools\TemuTools;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class CooperationControllerTest extends FeatureTestCase
{
    use WithFaker;

    private $userId;
    private $temuMap;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        $temuMap = factory(TemuSkuMap::class)->create();
        $temuMap->cw_access_token = TemuTools::makeToken($temuMap->user_id);
        $temuMap->save();
        $this->temuMap = $temuMap;
        $this->userId = $temuMap->user_id;
    }

    /**
     * @group Temu
     * 测试创建合作意向成功
     */
    public function testCreateCooperationSuccess()
    {
        $traceSn = $this->faker->numerify('SN#########');
        $queryData = [
            "intentionTraceSn" => $traceSn,
            "cwProviderCode" => "xxx",
            "cwProviderName" => "xxxx",
            "platform" => "Temu",
            "cwWarehouseCodeList" => [
                "yyy1",
                "yyy2",
            ],
            "cwWarehouseNameList" => [
                "yyyy1",
                "yyyy2",
            ],
            "serviceNeeds" => [
                1,
                2,
            ],
            "mainCategory" => "女装",
            "contactName" => "O5Kfo1GE7DkixKHcnyDeXnB1QGR7kA2KV1IDraTQq+lrBsZyVqCijOEdU5tYjF5CLO7oFdHUEUOVB3TECQCcetzpPV3FWI5yK/8LwD1qRphCiqfG7GwKy8yImUMol65MMnlh/IlfejtAycwIQrKY134BxD73cknu8J9udtBxi1kNGUkXy7tmOUvADAokkVuegC9LlV9ypLnx7lMBjkLD2rPHD7FFv+NcLW5+GmGJqR60Y9L0lnnj9cZ1AKOF+NpPgPH0aUJglehEQXC6DtvVf7xnshJMdHyvox/nsuFoKWG+aLw7WCGWyRcfmHf5vFpo1ftaEwPcFmss0DugVHGrO3toMCcqGUW/tXgw+JjMZOjXDxsVOm3Il/jKd0LT0x3Vx7Sk1gtij4n/OKsprO7jzhLy20VWKXCA6TtUoEjc6o5EecC30SjXhBo+/d70EzaHCBXS5dpTQl4nSDg9sISV8NR55wZxgvpB8USNwSD0qhx9Q3hVZOMuCo4y/RufQmHL",
            "contactPhone" => "LIXPuzbsUqVIf8Ljd41OyQA9NLTxIcVtRf8WxUGiJ/vMh9WQHtjP7hZVpDFaVsM1aYqtEO5u7vQSFe4C6iUICYrclxFNDQuX8XhLH1xAaUhcweISH/GG7awnylurIhT8tsqDOB9FahBnfu+xIT5q+X81KtqvafmJSa3F4X2tdkAszPzmeOQTYmLzM1dWK2kJMZDCMZHXyxAT0CozIHyn+D88lpYsXoF/E04hOYwZvZcO/OUF9ph8rHRPDcC0Y9fWg3nn/U4XZJjBDRlzK0D3ijdypkvbR93g0uqDVCBU09wWrhQxDZx5PdJ0qfAP3DUnP5/cayxW+MQ7Js/xRGAoSL3yJum0GTKubue4RnmLDqAZvWs03FOJjvrSKWdFWt5hUl5k3lM9jFwvWi/e2svW91S++K8yGxkDKTheA2ivbcRBQswyQS1bpfKPFqnRyRYoG1Zjv3JTOVkYBtpEMreHunGc3fHNF6Rfl5zatzhCAUkNSRCNJVEgg+eMM6+Bgy/z",
            "cargoVolume" => 10000,
            "remark" => "备注",
            "interface_type" => "bg.certified.warehouse.cooperation.create",
            "source_app_key" => "kkkkk",
            "target_app_key" => "kkkkkk",
            "scene_id" => "12345",
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $this->postJson(route('temu.cooperation.create'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertJsonFragment(['intentionTraceSn' => $traceSn]);
        // 断言已创建逻辑层
        $this->assertNotNull(TemuCooperationTrace::where('intention_trace_sn', $traceSn)->first());
    }
    /**
     * @group Temu
     * 测试重复创建合作意向成功
     */
    public function testReCreateCooperationSuccess()
    {
        $trace = factory(TemuCooperationTrace::class)->create();
        $traceSn = $trace->intention_trace_sn;
        $queryData = [
            "intentionTraceSn" => $traceSn,
            "cwProviderCode" => "xxx",
            "cwProviderName" => "xxxx",
            "platform" => "Temu",
            "cwWarehouseCodeList" => [
                "yyy1",
                "yyy2",
            ],
            "cwWarehouseNameList" => [
                "yyyy1",
                "yyyy2",
            ],
            "serviceNeeds" => [
                1,
                2,
            ],
            "mainCategory" => "女装",
            "contactName" => "O5Kfo1GE7DkixKHcnyDeXnB1QGR7kA2KV1IDraTQq+lrBsZyVqCijOEdU5tYjF5CLO7oFdHUEUOVB3TECQCcetzpPV3FWI5yK/8LwD1qRphCiqfG7GwKy8yImUMol65MMnlh/IlfejtAycwIQrKY134BxD73cknu8J9udtBxi1kNGUkXy7tmOUvADAokkVuegC9LlV9ypLnx7lMBjkLD2rPHD7FFv+NcLW5+GmGJqR60Y9L0lnnj9cZ1AKOF+NpPgPH0aUJglehEQXC6DtvVf7xnshJMdHyvox/nsuFoKWG+aLw7WCGWyRcfmHf5vFpo1ftaEwPcFmss0DugVHGrO3toMCcqGUW/tXgw+JjMZOjXDxsVOm3Il/jKd0LT0x3Vx7Sk1gtij4n/OKsprO7jzhLy20VWKXCA6TtUoEjc6o5EecC30SjXhBo+/d70EzaHCBXS5dpTQl4nSDg9sISV8NR55wZxgvpB8USNwSD0qhx9Q3hVZOMuCo4y/RufQmHL",
            "contactPhone" => "LIXPuzbsUqVIf8Ljd41OyQA9NLTxIcVtRf8WxUGiJ/vMh9WQHtjP7hZVpDFaVsM1aYqtEO5u7vQSFe4C6iUICYrclxFNDQuX8XhLH1xAaUhcweISH/GG7awnylurIhT8tsqDOB9FahBnfu+xIT5q+X81KtqvafmJSa3F4X2tdkAszPzmeOQTYmLzM1dWK2kJMZDCMZHXyxAT0CozIHyn+D88lpYsXoF/E04hOYwZvZcO/OUF9ph8rHRPDcC0Y9fWg3nn/U4XZJjBDRlzK0D3ijdypkvbR93g0uqDVCBU09wWrhQxDZx5PdJ0qfAP3DUnP5/cayxW+MQ7Js/xRGAoSL3yJum0GTKubue4RnmLDqAZvWs03FOJjvrSKWdFWt5hUl5k3lM9jFwvWi/e2svW91S++K8yGxkDKTheA2ivbcRBQswyQS1bpfKPFqnRyRYoG1Zjv3JTOVkYBtpEMreHunGc3fHNF6Rfl5zatzhCAUkNSRCNJVEgg+eMM6+Bgy/z",
            "cargoVolume" => 10000,
            "remark" => "备注",
            "interface_type" => "bg.certified.warehouse.cooperation.create",
            "source_app_key" => "kkkkk",
            "target_app_key" => "kkkkkk",
            "scene_id" => "12345",
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $this->postJson(route('temu.cooperation.create'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertJsonFragment(['intentionTraceSn' => $traceSn]);
        // 断言未重复创建逻辑层
        $this->assertEquals(1, TemuCooperationTrace::count());
    }
}
