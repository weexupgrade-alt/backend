<?php

namespace Tests\Api\SfExpress;

use App\Commodity;
use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class InventoryControllerTest extends FeatureTestCase
{
    use WithFaker;

    private string $api;// 库存查询接口
    private string $companyCode;
    private SfUser $sfUser;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        // 设置入库单下发接口路由
        $this->api = 'sf.inventory-list';
        $this->seed(TestingSeeder::class);
        // 设置测试用户ID
        config(['sf_express.test.user_id' => 80000]);
        $this->companyCode = 'ZMT';
        $sfUser = factory(SfUser::class)->create([
            'user_id'        => 80000,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code'   => $this->companyCode,
            'vendor_code'    => $this->companyCode,
            'vendor_name'    => $this->companyCode,
            'active'         => true,
        ]);
        $this->sfUser = $sfUser;
    }

    /**
     * 库存查询分页接口 - 构造基础查询数据
     */
    public function inventoryParams(): array
    {
        return [
            'currentPage' => 1,
            'pageSize'    => 10,
            'param'       => [
                'companyCode'   => $this->companyCode,
                'warehouseCode' => 'ZIPTO_IL1',
                'invRecDate'    => null,
                'searchType'    => 1,
                'itemCode'      => null,
            ],
        ];
    }

    /**
     * 构造至美通商品+SF SKU 关联数据+增加库存
     */
    public function inventoryListWithCommodity($count = 10)
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // 生成 SF SKU 关联的 SKU
        $sfCommodity = factory(SfCommodity::class)->create([
            'sku_no'       => $commodity->SKU,
            'user_id'      => 80000,
            'sf_user_id'   => $this->sfUser->id,
            'company_code' => $this->companyCode,
            'commodity_id' => $commodity->id,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'release_at'   => null,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
        ]);
        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'user_id'       => $commodity->user_id,
            'warehouse_id'  => $container->warehouse_id,
            'commodity_id'  => $commodity->id,
            'storage_area'  => Warehouse::AREA_RACK,
            'container_id'  => $container->container_id,
            'mounted_count' => 10,
            'box_id'        => $storageBox->id,
        ]);
        $commodity->addWarehouseMountedCount($count, 1);
        return $sfCommodity;
    }

    /**
     * @group SfExpress
     * 库存查询分页接口 - param 参数缺失
     */
    public function testInventoryListParamMissing()
    {
        $body = [
            'currentPage' => 1,
            'pageSize'    => 10,
        ];
        $response = $this->post(route($this->api), $body);
        $response->assertExactJson([
            'message' => 'Parameter is required',
            'code' => 400,
        ]);
    }

    /**
     * @group SfExpress
     * 库存查询分页接口 - 错误的仓库编码
     */
    public function testInventoryListInvalidWarehouseCode()
    {
        $body = $this->inventoryParams();
        $body['param']['warehouseCode'] = 'Zipto_IL2';
        $response = $this->post(route($this->api), $body);
        // 错误的仓库编码会查不到数据
        $response->assertExactJson([
            'code' => '1',
            'data' => [
                'currentPage' => $body['currentPage'],
                'pageList' => null,
                'pageSize' => $body['pageSize'],
                'total' => 0,
                'totalPage' => 1,
            ],
            'message' => 'Success',
            'result' => true,
        ]);
    }

    /**
     * @group SfExpress
     * 库存查询分页接口 - 对应的货主下无商品数据 - 会查不到数据
     */
    public function testInventoryListNoCommodity()
    {
        $body = $this->inventoryParams();
        $response = $this->post(route($this->api), $body);
        $response->assertExactJson([
            'code' => '1',
            'data' => [
                'currentPage' => $body['currentPage'],
                'pageList' => null,
                'pageSize' => $body['pageSize'],
                'total' => 0,
                'totalPage' => 1,
            ],
            'message' => 'Success',
            'result' => true,
        ]);
    }

    /**
     * @group SfExpress
     * 库存查询分页接口 - 正常查询 SKU参数为空 - 查询所有商品库存
     */
    public function testInventoryListAllCommodity()
    {
        // 搞点库存
        $this->inventoryListWithCommodity();
        $body = $this->inventoryParams();
        $body['param']['itemCode'] = null;
        $response = $this->post(route($this->api), $body);
        $response->assertStatus(200);
        $responseData = $response->json();

        $this->assertEquals('1', $responseData['code']);
        $this->assertTrue($responseData['result']);
        $this->assertEquals('Success', $responseData['message']);

        $data = $responseData['data'];
        $this->assertEquals(1, $data['currentPage']);
        $this->assertEquals(10, $data['pageSize']);
        $this->assertEquals(1, $data['total']);
        $this->assertEquals(1, $data['totalPage']);

        $pageList = $data['pageList'];
        $this->assertCount(1, $pageList);

        $item = $pageList[0];
        $this->assertEquals(10, $item['availableQty']);
        $this->assertEquals(0, $item['holdQty']);
        $this->assertEquals(10, $item['totalQty']);
        $this->assertEquals('ZMT', $item['companyCode']);
        $this->assertEquals('ZIPTO_IL1', $item['warehouseCode']);
    }

    /**
     * @group SfExpress
     * 库存查询分页接口 - 正常查询 SKU参数1个 SKU 查询
     */
    public function testInventoryListSingleSku()
    {
        // 搞点库存
        $sfCommodity = $this->inventoryListWithCommodity();
        $body = $this->inventoryParams();
        $body['param']['itemCode'] = (string)$sfCommodity->sku_no;
        $response = $this->post(route($this->api), $body);
        $response->assertStatus(200);
        $responseData = $response->json();

        $this->assertEquals('1', $responseData['code']);
        $this->assertTrue($responseData['result']);
        $this->assertEquals('Success', $responseData['message']);

        $data = $responseData['data'];
        $this->assertEquals(1, $data['currentPage']);
        $this->assertEquals(10, $data['pageSize']);
        $this->assertEquals(1, $data['total']);
        $this->assertEquals(1, $data['totalPage']);

        $pageList = $data['pageList'];
        $this->assertCount(1, $pageList);

        $item = $pageList[0];
        $this->assertEquals(10, $item['availableQty']);
        $this->assertEquals(0, $item['holdQty']);
        $this->assertEquals(10, $item['totalQty']);
        $this->assertEquals($this->companyCode, $item['companyCode']);
        $this->assertEquals('ZIPTO_IL1', $item['warehouseCode']);
    }

    /**
     * @group SfExpress
     * 库存查询分页接口 - 正常查询 2个 SKU 批量查询
     */
    public function testInventoryListMultipleSku()
    {
        // 搞点库存
        $sfCommodity1 = $this->inventoryListWithCommodity();
        $sfCommodity2 = $this->inventoryListWithCommodity(11);
        $body = $this->inventoryParams();
        $body['param']['itemCode'] = [
            (string)$sfCommodity1->sku_no,
            (string)$sfCommodity2->sku_no,
        ];
        $response = $this->post(route($this->api), $body);
        $response->assertStatus(200);
        $responseData = $response->json();

        $this->assertEquals('1', $responseData['code']);
        $this->assertTrue($responseData['result']);
        $this->assertEquals('Success', $responseData['message']);

        $data = $responseData['data'];
        $this->assertEquals(1, $data['currentPage']);
        $this->assertEquals(10, $data['pageSize']);
        $this->assertEquals(2, $data['total']);
        $this->assertEquals(1, $data['totalPage']);

        $pageList = $data['pageList'];
        $this->assertCount(2, $pageList);
        $item = $pageList[0];
        $this->assertEquals(10, $item['availableQty']);
        $this->assertEquals(0, $item['holdQty']);
        $this->assertEquals(10, $item['totalQty']);
        $this->assertEquals($this->companyCode, $item['companyCode']);
        $this->assertEquals('ZIPTO_IL1', $item['warehouseCode']);

        $item = $pageList[1];
        $this->assertEquals(11, $item['availableQty']);
        $this->assertEquals(0, $item['holdQty']);
        $this->assertEquals(11, $item['totalQty']);
        $this->assertEquals($this->companyCode, $item['companyCode']);
        $this->assertEquals('ZIPTO_IL1', $item['warehouseCode']);
    }

    /**
     * @group SfExpress
     * 库存查询分页接口 - 批次查询
     */
    public function testInventoryListBatch()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // ------------- 搞 2 个批次的库存 -------------
        // 生成 SF SKU 关联的 SKU
        $sfCommodity = factory(SfCommodity::class)->create([
            'sku_no'       => $commodity->SKU,
            'user_id'      => 80000,
            'sf_user_id'   => $this->sfUser->id,
            'company_code' => $this->companyCode,
            'commodity_id' => $commodity->id,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'release_at'   => null,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
        ]);
        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'user_id'       => $commodity->user_id,
            'warehouse_id'  => $container->warehouse_id,
            'commodity_id'  => $commodity->id,
            'storage_area'  => Warehouse::AREA_RACK,
            'container_id'  => $container->container_id,
            'mounted_count' => 5,
            'box_id'        => $storageBox->id,
            'put_on_at'     => Carbon::parse('2025-10-19 10:00:00'),
        ]);
        $commodity->addWarehouseMountedCount(5, 1);
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'release_at'   => null,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
        ]);
        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'user_id'       => $commodity->user_id,
            'warehouse_id'  => $container->warehouse_id,
            'commodity_id'  => $commodity->id,
            'storage_area'  => Warehouse::AREA_RACK,
            'container_id'  => $container->container_id,
            'mounted_count' => 6,
            'box_id'        => $storageBox->id,
            'put_on_at'     => Carbon::parse('2025-10-19 10:00:00'),
        ]);
        $commodity->addWarehouseMountedCount(6, 1);
        // ------------- 搞 2 个批次的库存 -------------

        $body = $this->inventoryParams();
        $body['param']['searchType'] = 2;
        $body['param']['itemCode'] = $sfCommodity->sku_no;
        $body['param']['invRecDate'] = '2025-10-19 00:00:00,2025-10-19 23:59:59';
        $response = $this->post(route($this->api), $body);
        $response->assertStatus(200);
        $responseData = $response->json();

        $this->assertEquals('1', $responseData['code']);
        $this->assertTrue($responseData['result']);
        $this->assertEquals('Success', $responseData['message']);

        $data = $responseData['data'];
        $this->assertEquals(1, $data['currentPage']);
        $this->assertEquals(10, $data['pageSize']);
        $this->assertEquals(2, $data['total']);
        $this->assertEquals(1, $data['totalPage']);

        $pageList = $data['pageList'];
        $this->assertCount(2, $pageList);
        $item = $pageList[0];
        $this->assertEquals(6, $item['availableQty']);
        $this->assertEquals(0, $item['holdQty']);
        $this->assertEquals(6, $item['totalQty']);
        $this->assertEquals($this->companyCode, $item['companyCode']);
        $this->assertEquals('ZIPTO_IL1', $item['warehouseCode']);

        $item = $pageList[1];
        $this->assertEquals(5, $item['availableQty']);
        $this->assertEquals(0, $item['holdQty']);
        $this->assertEquals(5, $item['totalQty']);
        $this->assertEquals($this->companyCode, $item['companyCode']);
        $this->assertEquals('ZIPTO_IL1', $item['warehouseCode']);
    }

    /**
     * @group SfExpress
     * 库存查询分页接口 - 批次查询 - 使用数组类型的时间条件
     */
    public function testInventoryListBatchArray()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // ------------- 搞 2 个批次的库存 -------------
        // 生成 SF SKU 关联的 SKU
        $sfCommodity = factory(SfCommodity::class)->create([
            'sku_no'       => $commodity->SKU,
            'user_id'      => 80000,
            'sf_user_id'   => $this->sfUser->id,
            'company_code' => $this->companyCode,
            'commodity_id' => $commodity->id,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'release_at'   => null,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
        ]);
        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'user_id'       => $commodity->user_id,
            'warehouse_id'  => $container->warehouse_id,
            'commodity_id'  => $commodity->id,
            'storage_area'  => Warehouse::AREA_RACK,
            'container_id'  => $container->container_id,
            'mounted_count' => 5,
            'box_id'        => $storageBox->id,
            'put_on_at'     => Carbon::parse('2025-10-19 10:00:00'),
        ]);
        $commodity->addWarehouseMountedCount(5, 1);
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'release_at'   => null,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
        ]);
        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'user_id'       => $commodity->user_id,
            'warehouse_id'  => $container->warehouse_id,
            'commodity_id'  => $commodity->id,
            'storage_area'  => Warehouse::AREA_RACK,
            'container_id'  => $container->container_id,
            'mounted_count' => 6,
            'box_id'        => $storageBox->id,
            'put_on_at'     => Carbon::parse('2025-10-19 10:00:00'),
        ]);
        $commodity->addWarehouseMountedCount(6, 1);
        // ------------- 搞 2 个批次的库存 -------------

        $body = $this->inventoryParams();
        $body['param']['searchType'] = 2;
        $body['param']['itemCode'] = $sfCommodity->sku_no;
        $body['param']['invRecDate'] = ['2025-10-19 00:00:00', '2025-10-19 23:59:59'];
        $response = $this->post(route($this->api), $body);
        $response->assertStatus(200);
        $responseData = $response->json();

        $this->assertEquals('1', $responseData['code']);
        $this->assertTrue($responseData['result']);
        $this->assertEquals('Success', $responseData['message']);

        $data = $responseData['data'];
        $this->assertEquals(1, $data['currentPage']);
        $this->assertEquals(10, $data['pageSize']);
        $this->assertEquals(2, $data['total']);
        $this->assertEquals(1, $data['totalPage']);

        $pageList = $data['pageList'];
        $this->assertCount(2, $pageList);
        $item = $pageList[0];
        $this->assertEquals(6, $item['availableQty']);
        $this->assertEquals(0, $item['holdQty']);
        $this->assertEquals(6, $item['totalQty']);
        $this->assertEquals($this->companyCode, $item['companyCode']);
        $this->assertEquals('ZIPTO_IL1', $item['warehouseCode']);

        $item = $pageList[1];
        $this->assertEquals(5, $item['availableQty']);
        $this->assertEquals(0, $item['holdQty']);
        $this->assertEquals(5, $item['totalQty']);
        $this->assertEquals($this->companyCode, $item['companyCode']);
        $this->assertEquals('ZIPTO_IL1', $item['warehouseCode']);
    }
}
