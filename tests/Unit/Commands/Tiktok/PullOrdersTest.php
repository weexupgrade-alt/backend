<?php

namespace Tests\Unit\Commands\Tiktok;

use App\Console\Commands\Sys\Tiktok\PullOrders;
use App\Models\Tiktok\TkOriginalOrder;
use App\Models\Tiktok\TkPullOrderUserConfig;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Http;
use Tests\FeatureTestCase;
use Tests\Traits\TiktokUtil;

class PullOrdersTest extends FeatureTestCase
{
    use WithFaker;
    use RefreshDatabase;
    use TiktokUtil;

    private $userConfig;
    private $shopInfo;
    private $tkWarehouseId;
    private $warehouse;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel();
        $this->seed(TestingSeeder::class);
        $this->userConfig = factory(TkPullOrderUserConfig::class)->create();
        $this->shopInfo = $this->userConfig->thirdPartyShopInfo;
        $this->tkWarehouseId = $this->faker->randomNumber(9, true);
        $this->warehouse = Warehouse::first();
        $this->shopInfo->tk_warehouse_map = [$this->tkWarehouseId => $this->warehouse->code];
        $this->shopInfo->save();
    }

    /**
     * @group Tiktok
     * 测试从TK请求拉取订单数据 - 成功
     */
    public function testPullOrdersSuccess()
    {
        // 模拟响应
        Http::fakeSequence() // TODO 会根据 next_page_token 获取下一页数据，潜在死循环风险
                ->push(json_encode(['code' => 0,'message' => 'Success', 'data' => ['next_page_token' => $this->faker->word(), 'orders' => []]]), 200)
                ->push(json_encode(['code' => 0,'message' => 'Success', 'data' => ['next_page_token' => '','orders' => []]]), 200)
                ->whenEmpty(Http::response());
        $this->assertEquals(0, $this->userConfig->tkTkPullOrderLog()->count()); // 拉取数据前没有日志
        $job = new PullOrders();
        $res = $job->handle();
        $this->assertEquals(0, $res);
        $log = $this->userConfig->tkTkPullOrderLog()->first();
        $this->assertEquals("SUCCESS", $log->pull_status);
    }

    /**
     * @group Tiktok
     * 测试从TK请求拉取订单数据并过滤 - 成功
     */
    public function testPullOrdersAndFilterSuccess()
    {
        $orders[] = $this->generateOrder();
        // 模拟响应
        Http::fake([
            '*' => Http::response(json_encode(['code' => 0,'message' => 'Success', 'data' => ['next_page_token' => '','orders' => $orders]]), 200)
        ]) ;
        $job = new PullOrders();
        $res = $job->handle();
        $this->assertEquals(0, $res);
    }

    /**
     * @group Tiktok
     * 测试从TK请求拉取订单数据并留下至美通订单 - 成功
     */
    public function testPullOrdersAndFilterZiptoSuccess()
    {
        $orders[] = $this->generateOrder(); // 非 ZIPTO 订单
        $orders[] = $this->generateOrder(['id' => $this->faker->randomNumber(9, true),'warehouse_id' => $this->tkWarehouseId,'status' => 'PAID']);
        // 模拟响应
        Http::fake([
            '*' => Http::response(json_encode(['code' => 0,'message' => 'Success', 'data' => ['next_page_token' => '','orders' => $orders]]), 200)
        ]) ;
        $this->assertEquals(0, TkOriginalOrder::count()); // 拉取前没有订单
        $job = new PullOrders();
        $job->handle();
        $this->assertEquals(1, TkOriginalOrder::count());
        $job->handle(); // 重复拉取
        $this->assertEquals(1, TkOriginalOrder::count()); // 订单号唯一，只插入一条数据
    }
}
