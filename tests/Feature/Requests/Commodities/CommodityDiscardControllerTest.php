<?php

namespace Feature\Requests\Commodities;

use App\BackendTask;
use App\BulkOutboundOrder;
use App\Commodity;
use App\CommodityDiscard;
use App\CommodityWarehouse;
use App\Jobs\BackendTaskProcessJob;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\OutboundOrderDeliveryItem;
use App\ShippingChannel;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Validation\Rule;
use Mockery;
use Mockery\MockInterface;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class CommodityDiscardControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $user = User::query()->find(80000);
        $this->user = $user;
    }

    /**
     * 校验 index 请求
     */
    public function testIndexRequest()
    {
        // 测试参数 state 为字符串
        $response = $this->adminSignIn()->getJson(route('admin.commodity-discard.index', [
            'state' => "dddddd",
        ]));
        $response->assertJsonPath('message', '状态 必须是个整数');

        // 测试参数 userId 为 1
        $response = $this->adminSignIn()->getJson(route('admin.commodity-discard.index', [
            'userId' => 1,
        ]));
        $response->assertJsonPath('message', '客户ID 的最小长度为 80000 位');

        // 测试参数 warehouseId 为 0
        $response = $this->adminSignIn()->getJson(route('admin.commodity-discard.index', [
            'warehouseId' => 0,
        ]));
        $response->assertJsonPath('message', 'warehouse id 的最小长度为 1 位');
    }

    /**
     * 校验 finish 请求
     */
    public function testFinishRequest()
    {
        // 测试参数 id 为字符串
        $response = $this->adminSignIn()->putJson(route('admin.commodity-discard.finish', [
            'id' => "dddddd",
        ]));
        $response->assertJsonPath('message', 'id 必须是个整数');

        // min
        $response = $this->adminSignIn()->putJson(route('admin.commodity-discard.finish', [
            'id' => 0,
        ]));
        $response->assertJsonPath('message', 'id 的最小长度为 1 位');
    }

    /**
     * 校验 cancel 请求
     */
    public function testCancelRequest()
    {
        // 测试参数 id 为字符串
        $response = $this->adminSignIn()->deleteJson(route('admin.commodity-discard.cancel', [
            'id' => "dddddd",
        ]));
        $response->assertJsonPath('message', 'id 必须是个整数');

        // min
        $response = $this->adminSignIn()->deleteJson(route('admin.commodity-discard.cancel', [
            'id' => 0,
        ]));
        $response->assertJsonPath('message', 'id 的最小长度为 1 位');

        // 随机 id
        $response = $this->adminSignIn()->deleteJson(route('admin.commodity-discard.cancel', [
            'id' => 999999999,
        ]));
        $response->assertJsonPath('message', '当前状态不能作废');
    }

    /**
     * 校验 batchCancel 请求
     */
    public function testBatchCancelRequest()
    {
        // 测试参数 ids 为字符串
        $response = $this->adminSignIn()->deleteJson(route('admin.commodity-discard.batch-cancel', [
            'ids' => "dddddd",
        ]));
        $response->assertJsonPath('message', 'ids 参数格式不正确');

        // 测试参数 state 为字符串
        $response = $this->adminSignIn()->deleteJson(route('admin.commodity-discard.batch-cancel', [
            'state' => "dddddd",
        ]));
        $response->assertJsonPath('message', '状态 必须是个整数');

        // 测试参数 multiSkuOrBarCode 为 1
        $response = $this->adminSignIn()->deleteJson(route('admin.commodity-discard.batch-cancel', [
            'multiSkuOrBarCode' => 1,
        ]));
        $response->assertJsonPath('message', '只有确认状态的弃置订单才能执行批量操作');

        // 测试参数 userId 为 1
        $response = $this->adminSignIn()->deleteJson(route('admin.commodity-discard.batch-cancel', [
            'userId' => 1,
        ]));
        $response->assertJsonPath('message', '客户ID 的最小长度为 80000 位');

        // 测试参数 warehouseId 为 0
        $response = $this->adminSignIn()->deleteJson(route('admin.commodity-discard.batch-cancel', [
            'warehouseId' => 0,
        ]));
        $response->assertJsonPath('message', 'warehouse id 的最小长度为 1 位');
    }

    /**
     * 校验 batchFinish 请求
     */
    public function testBatchFinishRequest()
    {
        // 测试参数 ids 为字符串
        $response = $this->adminSignIn()->putJson(route('admin.commodity-discard.batch-finish', [
            'ids' => "dddddd",
        ]));
        $response->assertJsonPath('message', 'ids 参数格式不正确');

        // 测试参数 state 为字符串
        $response = $this->adminSignIn()->putJson(route('admin.commodity-discard.batch-finish', [
            'state' => "dddddd",
        ]));
        $response->assertJsonPath('message', '状态 必须是个整数');

        // 测试参数 multiSkuOrBarCode 为 1
        $response = $this->adminSignIn()->putJson(route('admin.commodity-discard.batch-finish', [
            'multiSkuOrBarCode' => 1,
        ]));
        $response->assertJsonPath('message', '只有确认状态的弃置订单才能执行批量操作');

        // 测试参数 userId 为 1
        $response = $this->adminSignIn()->putJson(route('admin.commodity-discard.batch-finish', [
            'userId' => 1,
        ]));
        $response->assertJsonPath('message', '客户ID 的最小长度为 80000 位');

        // 测试参数 warehouseId 为 0
        $response = $this->adminSignIn()->putJson(route('admin.commodity-discard.batch-finish', [
            'warehouseId' => 0,
        ]));
        $response->assertJsonPath('message', 'warehouse id 的最小长度为 1 位');
    }

    /**
     * home index 请求
     */
    public function testHomeIndexRequest()
    {
        // 测试参数 userId 为 1
        $response = $this->signIn($this->user)->getJson(route('home.commodity-discard.index', [
            'userId' => 1,
        ]));
        $response->assertJsonPath('message', '客户ID 的最小长度为 80000 位');

        // 测试参数 warehouseId 为 0
        $response = $this->signIn($this->user)->getJson(route('home.commodity-discard.index', [
            'warehouseId' => 0,
        ]));
        $response->assertJsonPath('message', 'warehouse id 的最小长度为 1 位');
    }

    /**
     * home batchConfirm 请求
     */
    public function testHomeBatchConfirmRequest()
    {
        // 测试参数 ids 为字符串
        $response = $this->signIn($this->user)->putJson(route('home.commodity-discard.batch-confirm', [
            'ids' => "dddddd",
        ]));
        $response->assertJsonPath('message', 'ids 参数格式不正确');

        // 测试参数 multiSkuOrBarCode 为 1
        $response = $this->signIn($this->user)->putJson(route('home.commodity-discard.batch-confirm', [
            'multiSkuOrBarCode' => 1,
        ]));
        $response->assertJsonPath('message', '当前可执行的标的数目为0。');

        // 测试参数 userId 为 1
        $response = $this->signIn($this->user)->putJson(route('home.commodity-discard.batch-confirm', [
            'userId' => 1,
        ]));
        $response->assertJsonPath('message', '客户ID 的最小长度为 80000 位');

        // 测试参数 warehouseId 为 0
        $response = $this->signIn($this->user)->putJson(route('home.commodity-discard.batch-confirm', [
            'warehouseId' => 0,
        ]));
        $response->assertJsonPath('message', 'warehouse id 的最小长度为 1 位');
    }

    /**
     * home batchCancel 请求
     */
    public function testHomeBatchCancelRequest()
    {
        // 测试参数 ids 为字符串
        $response = $this->signIn($this->user)->deleteJson(route('home.commodity-discard.batch-cancel', [
            'ids' => "dddddd",
        ]));
        $response->assertJsonPath('message', 'ids 参数格式不正确');

        // 测试参数 multiSkuOrBarCode 为 1
        $response = $this->signIn($this->user)->deleteJson(route('home.commodity-discard.batch-cancel', [
            'multiSkuOrBarCode' => 1,
        ]));
        $response->assertJsonPath('message', '当前可执行的标的数目为0。');

        // 测试参数 userId 为 1
        $response = $this->signIn($this->user)->deleteJson(route('home.commodity-discard.batch-cancel', [
            'userId' => 1,
        ]));
        $response->assertJsonPath('message', '客户ID 的最小长度为 80000 位');

        // 测试参数 warehouseId 为 0
        $response = $this->signIn($this->user)->deleteJson(route('home.commodity-discard.batch-cancel', [
            'warehouseId' => 0,
        ]));
        $response->assertJsonPath('message', 'warehouse id 的最小长度为 1 位');
    }

}
