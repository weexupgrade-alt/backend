<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery\MockInterface;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/UsersController.php
 */
// @codingStandardsIgnoreStart
class UsersControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * @return void
     */
    public function testIndex()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('getUsers')->withAnyArgs()->andReturn([
                ['id' => 80000, 'status' => 'disabled', 'balance' => 100, 'credit' => 0, 'wallets' => []]
            ]);
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 100,
                'credit' => 0,
                'wallets' => [],
            ]);
        });
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680314447008',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680314447008',
                    'perPage' => '50',
                    'page' => '1',
                    'userId' => '82837',
                ),
            2 =>
                array(
                    'g' => '1680525970515',
                    'perPage' => '50',
                    'page' => '1',
                    'state' => 'active',
                ),
            3 =>
                array(
                    'g' => '1680525970515',
                    'perPage' => '50',
                    'page' => '1',
                    'state' => null,
                ),
            4 =>
                array(
                    'g' => '1680919596281',
                    'perPage' => '50',
                    'page' => '1',
                    'state' => null,
                ),
            5 =>
                array(
                    'g' => '1680525970515',
                    'perPage' => '50',
                    'page' => '1',
                    'state' => null,
                ),
            6 =>
                array(
                    'g' => '1681734493203',
                    'perPage' => '50',
                    'page' => '1',
                    'username' => null,
                    'userId' => '81672',
                ),
            7 =>
                array(
                    'g' => '1681781531347',
                    'perPage' => '50',
                    'page' => '1',
                    'userId' => 80000,
                    'state' => 'limited',
                ),
            8 =>
                array(
                    'g' => '1681781531347',
                    'perPage' => '50',
                    'page' => '1',
                    'userId' => 80000,
                    'state' => 'disabled',
                ),
            9 =>
                array(
                    'value' => '81862,82643,81608,81776,82421,82619,81715,81644,82736,82590,82621,82532,81750,82647,82570,82550,81753,82534,82785,81941,81694,81656,82572,82307,82057,81825,82346,82508,82762,81778,81701,82309,81639,82295,82596,81898,81805,82215,82077,82408,81728,81956,81617,82430,82086,81707,82220,82727,82678,81627,81774,81593,81722,81714,82329,81665,81959,81888,81700,81620,81880,82300,81998,81972,82388,81901,81873,81790,81803,81669,82755,81711,81982,82100,81878,81723,82207,81967,81731,82657,82056,81990,82072,81675,81926,82418,82250,81691,81607,82431,81743,81703,81973,82005,82136,82241,82285,82224,82096,82150,82277,82786,81904,82405,82283,81619,82158,82383,82375,82243,82082,82363,81900',
                    'op' => 'loadOptions',
                ),
            10 =>
                array(
                    'g' => '1680919596281',
                    'perPage' => '50',
                    'page' => '1',
                    'state' => null,
                ),
            11 =>
                array(
                    'g' => '1680919596282',
                    'perPage' => '50',
                    'page' => '1',
                    'state' => null,
                    'queryName' => 'test'
                ),
        );
        foreach ($bodyList as $k => $body) {
            /**
             * url = /admin/users
             * method = GET
             * body = [{"g":"1680314447008","perPage":"50","page":"1"},{"g":"1680314447008","perPage":"50","page":"1","userId":"82837"},{"g":"1680525970515","perPage":"50","page":"1","state":"active"},{"g":"1680525970515","perPage":"50","page":"1","state":null},{"g":"1680919596281","perPage":"50","page":"1","state":null},{"g":"1680525970515","perPage":"50","page":"1","state":null},{"g":"1681734493203","perPage":"50","page":"1","username":null,"userId":"81672"},{"g":"1681781531347","perPage":"50","page":"1","userId":null,"state":"limited"},{"g":"1681781531347","perPage":"50","page":"1","userId":null,"state":"disabled"},{"value":"81862,82643,81608,81776,82421,82619,81715,81644,82736,82590,82621,82532,81750,82647,82570,82550,81753,82534,82785,81941,81694,81656,82572,82307,82057,81825,82346,82508,82762,81778,81701,82309,81639,82295,82596,81898,81805,82215,82077,82408,81728,81956,81617,82430,82086,81707,82220,82727,82678,81627,81774,81593,81722,81714,82329,81665,81959,81888,81700,81620,81880,82300,81998,81972,82388,81901,81873,81790,81803,81669,82755,81711,81982,82100,81878,81723,82207,81967,81731,82657,82056,81990,82072,81675,81926,82418,82250,81691,81607,82431,81743,81703,81973,82005,82136,82241,82285,82224,82096,82150,82277,82786,81904,82405,82283,81619,82158,82383,82375,82243,82082,82363,81900","op":"loadOptions"},{"g":"1680919596281","perPage":"50","page":"1","state":null}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/users', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @group remove-like
     */
    public function testIndexSearch()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('getUsers')->withAnyArgs()->andReturn([
                ['id' => 80000, 'status' => 'disabled', 'balance' => 100, 'credit' => 0, 'wallets' => []]
            ]);
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 100,
                'credit' => 0,
                'wallets' => [],
            ]);
        });
        $user = User::query()->find(80000);
        $response = $this->adminSignIn()->json('GET', 'admin/users', ['username' => $user->username, 'phone' => $user->phone]);
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data['total']);
        $response = $this->adminSignIn()->json('GET', 'admin/users', ['queryName' => 't_']);
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data['total']);
        $this->assertEquals($user->name, $data['data'][0]['name']);
        $response = $this->adminSignIn()->json('GET', 'admin/users', ['queryName' => 't']);
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('查询名称至少需要2个字符。', $content['message']);
    }

    /**
     * @return void
     */
    public function testShow()
    {
        $this->mockUserPanel([
            'balance' => 100,
            'credit' => 0,
        ]);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/users/82882
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/users/80000', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testUpdate()
    {
        $this->mockUserPanel([
            'balance' => 100,
            'credit' => 0,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'id' => 80000,
                    'username' => 'YASN',
                    'phone' => '0086 574 8925 9433',
                    'email' => '3253436720@qq.com',
                    'name' => '雅杉实业',
                    'certificate_no' => null,
                    'certificate_image' => null,
                    'can_use_bulk_service' => true,
                    'can_use_direct_order' => false,
                    'can_use_return_plan' => true,
                    'can_use_check_repair' => false,
                    'can_claim' => true,
                    'shipping_insurance' => false,
                    'can_use_truck_service' => false,
                    'support_tickets' => true,
                    'credit' => '0.00',
                    'company' => null,
                    'state' => 'active',
                    'balance' => '996.24',
                    'address' => '浙江省宁波市鄞州区福明街道宁穿路1811号 金融硅谷产业园11号楼2502-2503室',
                    'mobile' => '13989344734',
                    'created_at' => '2023-03-21T08:08:34.000000Z',
                    'updated_at' => '2023-04-06T03:36:36.000000Z',
                    'user_type' => null,
                    'certified' => false,
                    'confirmed_clause' => true,
                    'discounts' => null,
                    'in_review_discounts' => null,
                    'discounts_review_state' => 'unsubmit',
                    'discounts_submitter_id' => null,
                    'discounts_submit_at' => null,
                    'discounts_reviewer_id' => null,
                    'discounts_review_at' => null,
                    'api_token' => null,
                    'confirmed_bulk_clause' => false,
                    'admin_user_id' => null,
                    'second_level_admin_id' => null,
                    'balance_lower_than' => null,
                    'aws_access_key_id' => null,
                    'aws_secret_access_key' => null,
                    'merchant_id' => null,
                    'email_verify' => 1,
                    'email_verify_token' => '221a790f396d4ee07af0988443b00a11',
                    'recommend_user_id' => 0,
                    'recommend_reward_status' => 0,
                    'erp_access_token' => null,
                    'erp_account_id' => null,
                    'default_warehouse' => 2,
                    'mobile_country_code' => 86,
                    'state_comment' => null,
                    'erp_name' => null,
                    'last_logged_at' => '2023-04-06 11:36:36',
                    'name_to_string' => 'YSSY',
                    'erp_names' => [User::ERP_DIANXIAOMI], // 可以是 null，也可以是 array
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/users/82882
             * method = PATCH
             * body = [{"id":82882,"username":"YASN","phone":"0086 574 8925 9433","email":"3253436720@qq.com","name":"\u96c5\u6749\u5b9e\u4e1a","certificate_no":null,"certificate_image":null,"can_use_bulk_service":true,"can_use_direct_order":false,"can_use_return_plan":true,"can_use_check_repair":false,"can_claim":true,"shipping_insurance":false,"can_use_truck_service":false,"support_tickets":true,"credit":"0.00","company":null,"state":"active","balance":"996.24","address":"\u6d59\u6c5f\u7701\u5b81\u6ce2\u5e02\u911e\u5dde\u533a\u798f\u660e\u8857\u9053\u5b81\u7a7f\u8def1811\u53f7 \u91d1\u878d\u7845\u8c37\u4ea7\u4e1a\u56ed11\u53f7\u697c2502-2503\u5ba4","mobile":"13989344734","created_at":"2023-03-21T08:08:34.000000Z","updated_at":"2023-04-06T03:36:36.000000Z","user_type":null,"certified":false,"confirmed_clause":true,"discounts":null,"in_review_discounts":null,"discounts_review_state":"unsubmit","discounts_submitter_id":null,"discounts_submit_at":null,"discounts_reviewer_id":null,"discounts_review_at":null,"api_token":null,"confirmed_bulk_clause":false,"admin_user_id":null,"second_level_admin_id":null,"balance_lower_than":null,"aws_access_key_id":null,"aws_secret_access_key":null,"merchant_id":null,"email_verify":1,"email_verify_token":"221a790f396d4ee07af0988443b00a11","recommend_user_id":0,"recommend_reward_status":0,"erp_access_token":null,"erp_account_id":null,"default_warehouse":2,"mobile_country_code":86,"state_comment":null,"erp_name":null,"last_logged_at":"2023-04-06 11:36:36","name_to_string":"YSSY"}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/users/80000', $body);
            $response->assertStatus(200);
            // 检查erp_names
            $this->assertDatabaseHas('users', [
                'id' => 80000,
                'erp_names' => json_encode([User::ERP_DIANXIAOMI]) // 确保是数组格式
            ]);
        }
    }

    /**
     * test 修改客户信息ERPNames 不符合要求
     *
     * @return void
     */
    public function testUpdateErrorERPNames()
    {
        $this->mockUserPanel([
            'balance' => 100,
            'credit' => 0,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'id' => 80000,
                    'username' => 'YASN',
                    'phone' => '0086 574 8925 9433',
                    'email' => '3253436720@qq.com',
                    'name' => '雅杉实业',
                    'certificate_no' => null,
                    'certificate_image' => null,
                    'can_use_bulk_service' => true,
                    'can_use_direct_order' => false,
                    'can_use_return_plan' => true,
                    'can_use_check_repair' => false,
                    'can_claim' => true,
                    'shipping_insurance' => false,
                    'can_use_truck_service' => false,
                    'support_tickets' => true,
                    'credit' => '0.00',
                    'company' => null,
                    'state' => 'active',
                    'balance' => '996.24',
                    'address' => '浙江省宁波市鄞州区福明街道宁穿路1811号 金融硅谷产业园11号楼2502-2503室',
                    'mobile' => '13989344734',
                    'created_at' => '2023-03-21T08:08:34.000000Z',
                    'updated_at' => '2023-04-06T03:36:36.000000Z',
                    'user_type' => null,
                    'certified' => false,
                    'confirmed_clause' => true,
                    'discounts' => null,
                    'in_review_discounts' => null,
                    'discounts_review_state' => 'unsubmit',
                    'discounts_submitter_id' => null,
                    'discounts_submit_at' => null,
                    'discounts_reviewer_id' => null,
                    'discounts_review_at' => null,
                    'api_token' => null,
                    'confirmed_bulk_clause' => false,
                    'admin_user_id' => null,
                    'second_level_admin_id' => null,
                    'balance_lower_than' => null,
                    'aws_access_key_id' => null,
                    'aws_secret_access_key' => null,
                    'merchant_id' => null,
                    'email_verify' => 1,
                    'email_verify_token' => '221a790f396d4ee07af0988443b00a11',
                    'recommend_user_id' => 0,
                    'recommend_reward_status' => 0,
                    'erp_access_token' => null,
                    'erp_account_id' => null,
                    'default_warehouse' => 2,
                    'mobile_country_code' => 86,
                    'state_comment' => null,
                    'erp_name' => null,
                    'last_logged_at' => '2023-04-06 11:36:36',
                    'name_to_string' => 'YSSY',
                    'erp_names' => ["123123"], // 可以是 null，也可以是 array
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/users/82882
             * method = PATCH
             * body = [{"id":82882,"username":"YASN","phone":"0086 574 8925 9433","email":"3253436720@qq.com","name":"\u96c5\u6749\u5b9e\u4e1a","certificate_no":null,"certificate_image":null,"can_use_bulk_service":true,"can_use_direct_order":false,"can_use_return_plan":true,"can_use_check_repair":false,"can_claim":true,"shipping_insurance":false,"can_use_truck_service":false,"support_tickets":true,"credit":"0.00","company":null,"state":"active","balance":"996.24","address":"\u6d59\u6c5f\u7701\u5b81\u6ce2\u5e02\u911e\u5dde\u533a\u798f\u660e\u8857\u9053\u5b81\u7a7f\u8def1811\u53f7 \u91d1\u878d\u7845\u8c37\u4ea7\u4e1a\u56ed11\u53f7\u697c2502-2503\u5ba4","mobile":"13989344734","created_at":"2023-03-21T08:08:34.000000Z","updated_at":"2023-04-06T03:36:36.000000Z","user_type":null,"certified":false,"confirmed_clause":true,"discounts":null,"in_review_discounts":null,"discounts_review_state":"unsubmit","discounts_submitter_id":null,"discounts_submit_at":null,"discounts_reviewer_id":null,"discounts_review_at":null,"api_token":null,"confirmed_bulk_clause":false,"admin_user_id":null,"second_level_admin_id":null,"balance_lower_than":null,"aws_access_key_id":null,"aws_secret_access_key":null,"merchant_id":null,"email_verify":1,"email_verify_token":"221a790f396d4ee07af0988443b00a11","recommend_user_id":0,"recommend_reward_status":0,"erp_access_token":null,"erp_account_id":null,"default_warehouse":2,"mobile_country_code":86,"state_comment":null,"erp_name":null,"last_logged_at":"2023-04-06 11:36:36","name_to_string":"YSSY"}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/users/80000', $body);
            $response->assertStatus(400);
            $response->assertJson(['message' => '不支持的ERP名称: 123123']);
        }
    }


    /**
     * 验证用支持ERP 列表是否符合预期
     * @group test-users-support-erp
     * @return void
     */
    public function testUserV3SupportERP()
    {
        // 预期应该支持的 ERP
        $expectSupportERP = [
            User::ERP_DIANXIAOMI,
            User::ERP_YICANG,
            User::ERP_MABANG,
            User::ERP_LINGXING,
            User::ERP_SELLFOX,
            User::ERP_SHOPELF,
            User::ERP_TONGTU,
            User::ERP_JHERP,
            User::ERP_LINGXING_WMS,
            User::ERP_SOGOODSELLER,
            User::ERP_ODOO,
            User::ERP_JSTERP,
            User::ERP_JACKYUN,
            User::ERP_WDT,
            User::ERP_YARBO,
            User::ERP_NETSUITE,
            User::ERP_HTYWMS,
            User::ERP_JIJIA,
            User::ERP_DATACACIQUES,
            User::ERP_STCTERP,
            User::ERP_MIAOSHOW,
            User::ERP_HORIZONMATRIX_US_ERP
        ];
        // 获取当前用户支持的 ERP 列表
        $response = $this->adminSignIn()->json('get', 'admin/erpList');
        $response->assertStatus(200);
        $supportERP = $response->json('data');
        $this->assertEquals($expectSupportERP, $supportERP);
        $this->assertSameSize($expectSupportERP, $supportERP);
    }
}
// @codingStandardsIgnoreEnd
