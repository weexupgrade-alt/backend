<?php

namespace Http\Controllers\Traits;

use App\AdminUser;
use App\BackendTask;
use App\Commodity;
use App\Models\Acl\WarehouseCommodity;
use App\Models\Async\ExportOrder;
use App\User;
use Lauthz\Facades\Enforcer;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class AdminCommoditiesControllerTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testShow()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.commodities.show';
        $url = route($baseUrl, [
            'commodity' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'commodity' => 1,
            'warehouseId' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('warehouse id 必须是个整数', $content['message']);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @group ExcelExport
     * @return void
     */
    public function testIndex()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.commodities.index';

        $url = route($baseUrl, [
            'categoryId' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('category id 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'isEnabled' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 is enabled 是无效的', $content['message']);

        $url = route($baseUrl, [
            'exportExcel' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 export excel 是无效的', $content['message']);

        $url = route($baseUrl, [
            'exportExcel' => 'true',
            'isEnabled' => true,
        ]);
        $response = $this->get($url);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);

        $url = route($baseUrl, [
            'userId' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('客户ID 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'warehouseId' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('warehouse id 必须是个整数', $content['message']);
    }
    /**
     * 测试更新小包商品数据
     * @group v333
     */
    public function testUpdateCommoditySuccess()
    {
        // 更新提示长度需大于5
        $commodity = factory(Commodity::class)->create();
        $update = $commodity->toArray();
        $update['SKU'] = '123';
        $response = $this->adminSignIn()->patchJson(route('admin.commodities.update', ['commodity' => $commodity->id]), $update)
            ->assertStatus(400);
        $response->assertJsonPath('message', 'SKU 长度不能少于 5 个字符');
    }
    /**
     * 测试更新大宗商品数据
     */
//    public function testUpdateBulkCommoditySuccess()
//    {
//        // 更新提示长度需大于5
//        $bulkCommodity = factory(Commodity::class)->create();
//        $this->adminSignIn()->patchJson(route('admin.bulk-commodities.update', ['bulk_commodity' => $bulkCommodity->id]), ['barCode' => '123'])
//            ->assertStatus(400)
//            ->assertSee('\u6761\u7801 \u7684\u6700\u5c0f\u957f\u5ea6\u4e3a 5 \u5b57\u7b26'); //条码 的最小长度为 5 字符
//        // 历史数据barCode长度小于5的，仍然可以更新
//        $commodityShortBarCode = factory(Commodity::class)->create([
//                'barCode' => 'BAR',
//        ]);
//        $declareValue = $this->faker->randomNumber(2);
//        $data = $commodityShortBarCode->toArray();
//        $data['declareValue'] = $declareValue;
//        $this->adminSignIn()->patchJson(route('admin.bulk-commodities.update', ['bulk_commodity' => $commodityShortBarCode->id]), $data)
//            ->assertStatus(200);
//        $this->assertEquals($declareValue, $commodityShortBarCode->fresh()->declareValue);
//    }

    /**
     * 测试更新小包商品数据，SKU 验证是忽略 unique_commodit_id 相同的商品
     */
//    public function testUpdateCommodityHasSameUniqueCommoditylSuccess()
//    {
//        $commodity = factory(Commodity::class)->create();
//        // unique_commodity_id 相同的产品不提示 SKU,barCode 重复
//        $uniqueCommodity = factory(UniqueCommodity::class)->create([
//            'user_id' => User::query()->first()->id,
//        ]);
//
//        $commodity->unique_commodity_id = $uniqueCommodity->id;
//        $commodity->save();
//        factory(Commodity::class)->create([
//            'user_id' => $commodity->user_id,
//            'SKU' => $commodity->SKU,
//            'barCode' => $commodity->barCode,
//            'unique_commodity_id' => $uniqueCommodity->id,
//        ]);
//
//
//        $declareValue = $this->faker->randomNumber(2);
//        $data = $commodity->toArray();
//        $data['declareValue'] = $declareValue;
//        $this->adminSignIn()->patchJson(route('admin.commodities.update', ['commodity' => $commodity->id]), $data)
//            ->assertStatus(200);
//        $this->assertEquals($declareValue, $commodity->fresh()->declareValue);
//    }

    /**
     * 测试更新小包商品数据，SKU 验证是忽略 unique_commodit_id 相同的商品
     */
//    public function testUpdateCommodityDontHasSameUniqueCommoditylSuccess()
//    {
//        $commodity = factory(Commodity::class)->create();
//        // unique_commodity_id 相同的产品不提示 SKU,barCode 重复
//        $uniqueCommodity = factory(UniqueCommodity::class)->create([
//            'user_id' => User::query()->first()->id,
//        ]);
//
//        $commodity->unique_commodity_id = $uniqueCommodity->id;
//        $commodity->save();
//        factory(Commodity::class)->create([
//            'user_id' => $commodity->user_id,
//            'SKU' => $commodity->SKU,
//            'barCode' => $commodity->barCode,
//        ]);
//
//        $response = $this->adminSignIn()->patchJson(route('admin.commodities.update', ['commodity' => $commodity->id]), $commodity->toArray());
//        $response->assertStatus(400);
//        $response->assertExactJson([
//            'message' => 'SKU 已存在',
//            'code' => 400,
//        ]);
//    }


    /**
     * 产品列表按仓库区分数据
     * @test
     * @return void
     */
    public function testIndexSuccess()
    {
        // 使用普通管理员
        $adminUser = AdminUser::query()->find(2);
        $warehouseId = $adminUser->default_warehouse;
        $userId = User::query()->find(80000);

        $commodity1 = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);

        $commodity2 = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);

        WarehouseCommodity::createWarehouseCommodityRelation($warehouseId, $commodity1->id);

        // 给管理员分配角色
        Enforcer::addRoleForUser((string)$adminUser->id, 'r_' . $adminUser->role_id);

        // 给管理员分配产品列表权限
        Enforcer::addPermissionForUser(
            'r_' . $adminUser->role_id,
            (string)$warehouseId,
            'admin.commodities.index',
            'r.admin_rule.password_verify == 1',
            'allow'
        );

        $this->adminSignIn($adminUser);
        $baseUrl = 'admin.commodities.index';

        $url = route($baseUrl);
        $response = $this->get($url);
        $response->assertStatus(200);

        $response->assertSee($commodity1->id);
        $response->assertDontSee($commodity2->id);

        // 给管理员分配「完整数据访问」权限，可以看到所有仓库的产品
        Enforcer::addPermissionForUser(
            'r_' . $adminUser->role_id,
            (string)$warehouseId,
            'admin.commodities.full-access',
            'allow'
        );

        $this->adminSignIn($adminUser);
        $baseUrl = 'admin.commodities.index';

        $url = route($baseUrl);
        $response = $this->get($url);
        $response->assertStatus(200);

        $response->assertSee($commodity1->id);
        $response->assertSee($commodity2->id);
    }

    /**
     * @test
     * @group ExcelExport
     * @return void
     */
    public function testIndexExportExcelWithGetIds()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.commodities.index';

        // 创建测试商品数据
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        // 测试 getIds = true 的情况
        $url = route($baseUrl, [
            'exportExcel' => 'true',
            'getIds' => true,
            'ids' => $commodity1->id . ',' . $commodity2->id,
        ]);
        $response = $this->get($url);
        $response->assertStatus(200);

        // 返回应该是查询构建器，这里我们验证响应结构
        $responseContent = $response->getContent();
        $this->assertNotEmpty($responseContent);
    }

    /**
     * @test
     * @group ExcelExport
     * @return void
     */
    public function testIndexExportExcelWithGetExportList()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.commodities.index';

        // 创建测试商品数据
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        // 测试 getExportList = true 的情况
        $url = route($baseUrl, [
            'exportExcel' => 'true',
            'getExportList' => true,
            'ids' => $commodity1->id . ',' . $commodity2->id,
        ]);
        $response = $this->get($url);
        $response->assertStatus(200);

        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);

        // 验证返回的数据结构包含商品信息
        $this->assertIsArray($responseArray);
        if (!empty($responseArray)) {
            // 检查是否包含预期的字段
            $firstItem = $responseArray[0] ?? null;
            if ($firstItem) {
                $this->assertArrayHasKey('id', $firstItem);
                // 验证添加的字段
                $this->assertArrayHasKey('getTotalCount', $firstItem);
                $this->assertArrayHasKey('category', $firstItem);
            }
        }
    }

    /**
     * @test
     * @group ExcelExport
     * @return void
     */
    public function testIndexExportExcelWithIdsFilter()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.commodities.index';

        // 创建测试商品数据
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        // 测试带 ids 参数的默认导出情况
        $url = route($baseUrl, [
            'exportExcel' => 'true',
            'ids' => $commodity1->id . ',' . $commodity2->id,
        ]);
        $response = $this->get($url);
        $response->assertStatus(200);

        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);

        // 验证创建了后台任务
        $this->assertArrayHasKey('data', $responseArray);
        $this->assertArrayHasKey('id', $responseArray['data']);
        $this->assertArrayHasKey('taskName', $responseArray['data']);
        $this->assertArrayHasKey('res', $responseArray['data']);

        // 验证后台任务确实被创建
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);

        $taskId = $responseArray['data']['id'];
        // 插入到确认出库单 ID 表
        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->post('/async-excel-writer-task-data', [
            'taskId' => $taskId,
            'exportExcel' => true,
            'ids' => $commodity1->id . ',' . $commodity2->id,
            'identifying' => 'AsyncTask',
            'AdminUserId' => 1,
        ]);
        $response->assertStatus(200);
        // 检查数据是否正确
        $res = ExportOrder::query()->where('task_id', $taskId)
            ->first();
        $this->assertEquals($res->order_ids[0], $commodity1->id);
        // 获取导出订单信息 - 成功
        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->get('/async-excel-writer-task-get-data?' . http_build_query([
                'taskId' => $taskId, 'exportExcel' => true,
                'identifying' => 'AsyncTask', 'getExportList' => true, 'AdminUserId' => 1
            ]));
        $this->assertEquals(200, $response->getStatusCode());
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);

        $this->assertEquals(2, count($responseArray['data']));
        $this->assertEquals('continue', $responseArray['state']);
        //获取导出订单信息 - 获取完成 应该返回 end
        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->get('/async-excel-writer-task-get-data?' . http_build_query([
                'taskId' => $taskId, 'exportExcel' => true,
                'identifying' => 'AsyncTask', 'getExportList' => true, 'AdminUserId' => 1
            ]));
        $this->assertEquals(200, $response->getStatusCode());
        $responseContent2 = $response->getContent();
        $responseArray2 = json_decode($responseContent2, true);
        $this->assertEquals('end', $responseArray2['state']);
    }

    /**
     * @test
     * @group ExcelExport123
     * @return void
     */
    public function testIndexClientExportExcelWithIdsFilter()
    {
        $this->signIn(User::query()->find(80000));
        $baseUrl = 'home.commodities.index';

        // 创建测试商品数据
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        // 测试带 ids 参数的默认导出情况
        $url = route($baseUrl, [
            'exportExcel' => 'true',
            'ids' => $commodity1->id . ',' . $commodity2->id,
        ]);
        $response = $this->get($url);
        $response->assertStatus(200);

        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);

        // 验证创建了后台任务
        $this->assertArrayHasKey('data', $responseArray);
        $this->assertArrayHasKey('id', $responseArray['data']);
        $this->assertArrayHasKey('taskName', $responseArray['data']);
        $this->assertArrayHasKey('res', $responseArray['data']);

        // 验证后台任务确实被创建
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);

        $taskId = $responseArray['data']['id'];
        // 插入到确认出库单 ID 表
        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->post('/async-excel-writer-task-data', [
            'taskId' => $taskId,
            'exportExcel' => true,
            'ids' => $commodity1->id . ',' . $commodity2->id,
            'identifying' => 'AsyncTask',
            'UserId' => 80000,
        ]);
        $response->assertStatus(200);
        // 检查数据是否正确
        $res = ExportOrder::query()->where('task_id', $taskId)
            ->first();
        $this->assertEquals($res->order_ids[0], $commodity1->id);
        // 获取导出订单信息 - 成功
        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->get('/async-excel-writer-task-get-data?' . http_build_query([
                'taskId' => $taskId, 'exportExcel' => true,
                'identifying' => 'AsyncTask', 'getExportList' => true, 'UserId' => 80000
            ]));
        $this->assertEquals(200, $response->getStatusCode());
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);

        $this->assertEquals(2, count($responseArray['data']));
        $this->assertEquals('continue', $responseArray['state']);
        //获取导出订单信息 - 获取完成 应该返回 end
        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->get('/async-excel-writer-task-get-data?' . http_build_query([
                'taskId' => $taskId, 'exportExcel' => true,
                'identifying' => 'AsyncTask', 'getExportList' => true, 'UserId' => 80000
            ]));
        $this->assertEquals(200, $response->getStatusCode());
        $responseContent2 = $response->getContent();
        $responseArray2 = json_decode($responseContent2, true);
        $this->assertEquals('end', $responseArray2['state']);
    }
}
// @codingStandardsIgnoreEnd
