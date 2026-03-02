<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Services\Global\Warehouse\FeatureControlService;
use App\Warehouse;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class WarehouseAddressControllerTest extends FeatureTestCase
{
    use WithFaker;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * 测试仓库列表获取成功，且 feature_config 有默认值
     */
    public function testIndexSuccess()
    {
        // 创建一个没有 feature_config 的仓库
        $warehouse = factory(Warehouse::class)->create([
            'feature_config' => null
        ]);

        $response = $this->adminSignIn()->get(route('admin.warehouse-address.index'));

        $response->assertStatus(200);
        
        // 验证返回的数据中 feature_config 已被补全
        $response->assertJsonFragment([
            'id' => $warehouse->id,
            'feature_config' => [
                FeatureControlService::FEATURE_INBOUND_CREATE => true,
                FeatureControlService::FEATURE_OUTBOUND_CREATE => [
                    'outbound_order' => true,
                    'customer_label' => true,
                    'bill_to_third' => true,
                    'transfer' => true,
                ],
                FeatureControlService::FEATURE_RETURN_CREATE => true,
            ]
        ]);
    }

    /**
     * 测试仓库详情获取成功，且 feature_config 有默认值
     */
    public function testEditSuccess()
    {
        $warehouse = factory(Warehouse::class)->create([
            'feature_config' => null
        ]);

        $response = $this->adminSignIn()->get(route('admin.warehouse-address.edit', ['warehouse_address' => $warehouse->id]));

        $response->assertStatus(200);
        
        $response->assertJsonFragment([
            'id' => $warehouse->id,
            'feature_config' => [
                FeatureControlService::FEATURE_INBOUND_CREATE => true,
                FeatureControlService::FEATURE_OUTBOUND_CREATE => [
                    'outbound_order' => true,
                    'customer_label' => true,
                    'bill_to_third' => true,
                    'transfer' => true,
                ],
                FeatureControlService::FEATURE_RETURN_CREATE => true,
            ]
        ]);
    }

    /**
     * 测试更新仓库 feature_config 成功
     */
    public function testUpdateSuccess()
    {
        $warehouse = factory(Warehouse::class)->create();

        $newConfig = [
            'inbound_create' => false,
            'outbound_create' => [
                'outbound_order' => false
            ]
        ];

        // 构造请求数据，包含必填字段
        $data = [
            'id' => $warehouse->id,
            'phone' => '1234567890',
            'postal_code' => '12345',
            'state' => 'CA',
            'city' => 'Los Angeles',
            'street1' => 'Test Street',
            'contact_name' => 'Test Contact',
            'code' => 'TEST_WH',
            'active' => true,
            'gmt_offset' => '+8',
            'feature_config' => $newConfig
        ];

        $response = $this->adminSignIn()->put(route('admin.warehouse-address.update', ['warehouse_address' => $warehouse->id]), $data);

        $response->assertStatus(200);

        // 验证数据库中 feature_config 已更新，且缺失字段被默认值补全
        $updatedWarehouse = Warehouse::find($warehouse->id);
        $this->assertEquals(false, $updatedWarehouse->feature_config['inbound_create']);
        $this->assertEquals(false, $updatedWarehouse->feature_config['outbound_create']['outbound_order']);
        $this->assertEquals(true, $updatedWarehouse->feature_config['outbound_create']['customer_label']); // 默认补全
        $this->assertEquals(true, $updatedWarehouse->feature_config['return_create']); // 默认补全
    }
}
