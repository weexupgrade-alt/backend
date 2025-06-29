<?php

namespace Http\Controllers\Traits;

use App\AdminUser;
use App\BackendTask;
use App\Commodity;
use App\Models\Acl\WarehouseCommodity;
use App\User;
use Lauthz\Facades\Enforcer;
use Tests\Unit\UnitTestCase;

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
}
// @codingStandardsIgnoreEnd
