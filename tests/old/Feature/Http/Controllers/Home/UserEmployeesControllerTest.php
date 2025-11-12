<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\User;
use App\UserEmployee;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/UserEmployeesController.php
 */
class UserEmployeesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);
    }


    /**
     * @group remove-like
     * @return void
     */
    public function testIndex()
    {
        $userEmployees = factory(UserEmployee::class)->create(['user_id' => 80000]);
        $bodyList = array(
            0 =>
                array(
                    'g' => '1681564422264',
                    'username' => $userEmployees->username,
                    'name' => $userEmployees->name,
                    'perPage' => '50',
                    'page' => '1',
                    'status' => 'true',
                ),
                array(
                    'g' => '1681564422264',
                    'username' => $userEmployees->username,
                    'name' => $userEmployees->name,
                    'perPage' => '50',
                    'page' => '1',
                    'status' => 'false',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/user-employees
             * method = GET
             * body = [{"g":"1681564422264","perPage":"50","page":"1"}]
             */
            $response = $this->json('GET', 'home/user-employees', $body);
            $response->assertStatus(200);
            $data = $response->json("data");
            if ('true' == $body['status']) {
                $this->assertEquals(1, $data['total']);
            } else {
                $this->assertEquals(0, $data['total']);
            }
        }
    }

    /**
     * @return void
     */
    public function testCreate()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/user-employees/create
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'home/user-employees/create', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testStore()
    {
        $bodyList = array(
            0 =>
                array(
                    'name' => '测试子账号一',
                    'username' => 'sub_test_1',
                    'status' => true,
                    'password' => 'test123',
                    'permissions' =>
                        array(
                            'messages' =>
                                array(
                                    0 => 'home.messages.index',
                                    1 => 'home.messages.mark-all-as-read,home.messages.read-all-new,home.messages.read-all,home.messages.read-all-batch',
                                    2 => 'home.messages.show',
                                ),
                            'commodities' =>
                                array(
                                    0 => 'home.commodities.index',
                                    1 => 'home.commodities.store,home.commodities.create',
                                    2 => 'home.commodities.batch-store,home.commodities.create',
                                    3 => 'home.commodities.show',
                                    4 => 'home.commodities.update,home.commodities.edit',
                                    5 => 'home.commodities.enable',
                                    6 => 'home.commodities.print',
                                    7 => 'home.commodities.change-type',
                                ),
                            'bulk-commodity-discard' =>
                                array(
                                    0 => 'bulk.commodities.index,bulk.commodity-discard.create',
                                    1 => 'bulk.commodity-discard.index',
                                    2 => 'bulk.commodity-discard.update',
                                    3 => 'bulk.commodity-discard.confirm',
                                ),
                        ),
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/user-employees
             * method = POST
             * body = [{"name":"\u6d4b\u8bd5\u5b50\u8d26\u53f7\u4e00","username":"sub_test_1","status":true,"password":"test123","permissions":{"messages":["home.messages.index","home.messages.mark-all-as-read,home.messages.read-all-new,home.messages.read-all,home.messages.read-all-batch","home.messages.show"],"commodities":["home.commodities.index","home.commodities.store,home.commodities.create","home.commodities.batch-store,home.commodities.create","home.commodities.show","home.commodities.update,home.commodities.edit","home.commodities.enable","home.commodities.print","home.commodities.change-type"],"bulk-commodity-discard":["bulk.commodities.index,bulk.commodity-discard.create","bulk.commodity-discard.index","bulk.commodity-discard.update","bulk.commodity-discard.confirm"]}}]
             */
            $response = $this->json('POST', 'home/user-employees', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testShow()
    {
        $userEmployee = factory(UserEmployee::class)->create(['user_id' => 80000]);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/user-employees/487972004780183552
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'home/user-employees/' . $userEmployee->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testUpdate()
    {
        $bodyList = array(
            0 =>
                array(
                    'name' => '测试子账号一',
                    'username' => 'sub_test_1',
                    'status' => true,
                    'permissions' =>
                        array(
                            'messages' =>
                                array(
                                    0 => 'home.messages.index',
                                    1 => 'home.messages.mark-all-as-read,home.messages.read-all-new,home.messages.read-all,home.messages.read-all-batch',
                                    2 => 'home.messages.show',
                                ),
                            'commodities' =>
                                array(
                                    0 => 'home.commodities.index',
                                    1 => 'home.commodities.store,home.commodities.create',
                                    2 => 'home.commodities.batch-store,home.commodities.create',
                                    3 => 'home.commodities.show',
                                    4 => 'home.commodities.update,home.commodities.edit',
                                    5 => 'home.commodities.enable',
                                    6 => 'home.commodities.print',
                                    7 => 'home.commodities.change-type',
                                ),
                            'bulk-commodity-discard' =>
                                array(
                                    0 => 'bulk.commodities.index,bulk.commodity-discard.create',
                                    1 => 'bulk.commodity-discard.index',
                                    2 => 'bulk.commodity-discard.update',
                                    3 => 'bulk.commodity-discard.confirm',
                                ),
                            'reutrn-plan-commodities' =>
                                array(
                                    0 => 'return-plan.commodities.store,return-plan.commodities.batch-store,return-plan.commodities.create',
                                    1 => 'return-plan.commodities.index',
                                    2 => 'return-plan.commodities.show',
                                    3 => 'return-plan.commodities.show,return-plan.commodities.update,return-plan.commodities.edit',
                                    4 => 'return-plan.commodities.print',
                                    5 => 'return-plan.commodities.discard',
                                    6 => 'return-plan.commodities.change-type',
                                    7 => 'return-plan.commodities.destroy',
                                ),
                        ),
                ),
            1 =>
                array(
                    'name' => 'fu',
                    'username' => '123456',
                    'status' => true,
                    'password' => '123456',
                    'permissions' =>
                        array(
                            'accounts' =>
                                array(
                                    0 => 'home.account.change-password',
                                ),
                            'employees' =>
                                array(
                                    0 => 'home.user-employees.index',
                                    1 => 'home.user-employees.store,home.user-employees.create',
                                    2 => 'home.user-employees.show,home.user-employees.update,home.user-employees.edit',
                                    3 => 'home.user-employees.show',
                                    4 => 'home.user-employees.destroy',
                                ),
                            'bulk-index' =>
                                array(
                                    0 => 'bulk.index',
                                ),
                            'warehouses' =>
                                array(
                                    0 => 'home.warehouse-address.set-default',
                                ),
                            'commodities' =>
                                array(
                                    0 => 'home.commodities.index',
                                    1 => 'home.commodities.store,home.commodities.create',
                                    2 => 'home.commodities.batch-store,home.commodities.create',
                                    3 => 'home.commodities.show',
                                    4 => 'home.commodities.update,home.commodities.edit',
                                    5 => 'home.commodities.enable',
                                    6 => 'home.commodities.print',
                                    7 => 'home.commodities.change-type',
                                ),
                            'reutrn-plan' =>
                                array(
                                    0 => 'return-plan.index',
                                    1 => 'bulk.commodities.index,return-plan.return-plan-entries.store,return-plan.return-plan-entries.batch-store,return-plan.return-plan-entries.create',
                                    2 => 'return-plan.return-plan-entries.index',
                                    3 => 'return-plan.return-plan-entries.show',
                                    4 => 'bulk.commodities.index,return-plan.return-plan-entries.show,return-plan.return-plan-entries.update,return-plan.return-plan-entries.edit',
                                    5 => 'return-plan.return-plan-entries.confirm',
                                    6 => 'return-plan.return-plan-entries.batch-confirm',
                                    7 => 'return-plan.return-plan-entries.destroy',
                                ),
                            'direct-orders' =>
                                array(
                                    0 => 'home.direct-orders.create,home.shipping-channels.all,home.shipping-channels.index,home.commodities.index,home.outbound-orders.store,home.outbound-orders.batch-store',
                                ),
                            'return-orders' =>
                                array(
                                    0 => 'home.return-orders.store,home.return-orders.create,home.shipping-channels.all,home.shipping-channels.index,home.commodities.index',
                                    1 => 'home.return-orders.create,home.shipping-channels.all,home.shipping-channels.index,home.return-orders.batch-store',
                                    2 => 'home.return-orders.index',
                                    3 => 'home.return-orders.show',
                                    4 => 'home.return-orders.show,home.return-orders.update,home.return-orders.edit,home.shipping-channels.all,home.shipping-channels.index,home.commodities.index',
                                    5 => 'home.return-orders.confirm',
                                    6 => 'home.shipping-orders.update-order-manually,home.shipping-orders.edit-order-manually',
                                    7 => 'home.return-orders.destroy',
                                ),
                            'inventory-logs' =>
                                array(
                                    0 => 'home.inventory-logs.index',
                                ),
                            'outbound-orders' =>
                                array(
                                    0 => 'home.outbound-orders.create,home.shipping-channels.all,home.shipping-channels.index,home.commodities.index,home.outbound-orders.store',
                                    1 => 'home.outbound-orders.create,home.shipping-channels.all,home.shipping-channels.index,home.outbound-orders.batch-store',
                                    2 => 'home.shipping-channels.all,home.outbound-orders.index,home.outbound-orders.stock-out-index',
                                    3 => 'home.outbound-orders.show',
                                    4 => 'home.outbound-orders.show,home.outbound-orders.edit,home.outbound-orders.update,home.shipping-channels.all,home.shipping-channels.index,home.commodities.index',
                                    5 => 'home.outbound-orders.confirm,home.outbound-orders.batch-confirm,home.outbound-orders.spread-batch-confirm',
                                    6 => 'home.outbound-orders.cancel-confirm,home.outbound-orders.batch-confirm',
                                    7 => 'home.outbound-orders.duplicate',
                                    8 => 'home.outbound-orders.destroy,home.outbound-orders.batch-delete,home.outbound-orders.spread-batch-delete',
                                ),
                            'support-tickets' =>
                                array(
                                    0 => 'home.support-tickets.index',
                                    1 => 'home.support-tickets.choose-category,home.support-tickets.store,home.support-tickets.create',
                                    2 => 'home.support-tickets.show',
                                    3 => 'home.support-tickets.close,home.support-tickets.reopen,home.support-tickets.reply,home.support-tickets.show,home.support-tickets.update,home.support-tickets.edit',
                                ),
                            'bulk-commodities' =>
                                array(
                                    0 => 'bulk.commodities.index',
                                    1 => 'bulk.commodities.store,bulk.commodities.create',
                                    2 => 'bulk.commodities.batch-store,bulk.commodities.create',
                                    3 => 'bulk.commodities.show',
                                    4 => 'bulk.commodities.show,bulk.commodities.update,bulk.commodities.edit',
                                    5 => 'home.commodities.enable',
                                    6 => 'bulk.commodities.print',
                                    7 => 'bulk.commodities.change-type',
                                    8 => 'bulk.commodities.discard',
                                    9 => 'bulk.commodities.destroy',
                                    10 => 'bulk.commodities.enable',
                                    11 => 'bulk.commodities.add-barcodes',
                                    12 => 'bulk.commodities.storage-records',
                                ),
                            'warehouse-entries' =>
                                array(
                                    0 => 'home.warehouse-entries.index',
                                    1 => 'home.commodities.index,home.warehouse-entries.store,home.warehouse-entries.create',
                                    2 => 'home.warehouse-entries.batch-store,home.warehouse-entries.create',
                                    3 => 'home.warehouse-entries.detail,home.warehouse-entries.show',
                                    4 => 'home.commodities.index,home.warehouse-entries.update,home.warehouse-entries.edit',
                                    5 => 'home.commodities.index,home.warehouse-entries.update-before-shipping,home.warehouse-entries.edit',
                                    6 => 'home.warehouse-entries.change-state',
                                    7 => 'home.warehouse-entries.print',
                                    8 => 'home.warehouse-entries.destroy',
                                    9 => 'home.warehouse-entries.spread-batch-delete',
                                ),
                            'reutrn-plan-errors' =>
                                array(
                                    0 => 'return-plan.errors.store,return-plan.errors.create',
                                    1 => 'return-plan.errors.index',
                                    2 => 'return-plan.errors.show',
                                    3 => 'return-plan.errors.show,return-plan.errors.update,return-plan.errors.edit',
                                    4 => 'return-plan.errors.destroy',
                                ),
                            'bulk-outbound-orders' =>
                                array(
                                    0 => 'bulk.outbound-orders.store,bulk.outbound-orders.batch-store,bulk.outbound-orders.create,bulk.commodities.index,bulk.amazon-warehouses',
                                    1 => 'bulk.outbound-orders.index',
                                    2 => 'bulk.outbound-orders.show',
                                    3 => 'bulk.commodities.index,bulk.amazon-warehouses,bulk.outbound-orders.show,bulk.outbound-orders.update,bulk.outbound-orders.destroy,bulk.outbound-orders.edit',
                                    4 => 'bulk.outbound-orders.remark-save,bulk.outbound-orders.remark-edit',
                                    5 => 'bulk.outbound-orders.change-state,bulk.outbound-orders.spread-batch-confir',
                                    6 => 'bulk.outbound-orders.destroy,bulk.outbound-orders.spread-batch-delete',
                                    7 => 'bulk.outbound-orders.upload-packing-slip,bulk.outbound-orders.get-packing-slip',
                                    8 => 'bulk.outbound-orders.export-sub-boxes',
                                    9 => 'bulk.outbound-order-delivery.address-edit,bulk.outbound-order-delivery.address-save',
                                    10 => 'bulk.outbound-order-delivery-boxes.store,bulk.outbound-order-delivery-boxes.create',
                                    11 => 'bulk.outbound-order-delivery-boxes.index',
                                    12 => 'bulk.outbound-order-delivery-boxes.show',
                                    13 => 'bulk.outbound-order-delivery-boxes.update,bulk.outbound-order-delivery-boxes.edit',
                                    14 => 'bulk.outbound-order-delivery-boxes.destroy',
                                    15 => 'bulk.outbound-order-deliveries.index,bulk.outbound-order-deliveries.store,bulk.outbound-order-deliveries.create,bulk.outbound-order-deliveries.show,bulk.outbound-order-deliveries.update,bulk.outbound-order-deliveries.destroy,bulk.outbound-order-deliveries.edit',
                                    16 => 'bulk.outbound-order-deliveries.update-slip',
                                    17 => 'bulk.outbound-order-deliveries.batch-edit-tracking,bulk.outbound-order-deliveries.batch-upload-tracking',
                                ),
                            'warehouse-commodities' =>
                                array(
                                    0 => 'home.warehouse-commodities.index',
                                    1 => 'home.warehouse-commodities.batch',
                                ),
                            'bulk-commodity-discard' =>
                                array(
                                    0 => 'bulk.commodities.index,bulk.commodity-discard.create',
                                    1 => 'bulk.commodity-discard.index',
                                    2 => 'bulk.commodity-discard.update',
                                    3 => 'bulk.commodity-discard.confirm',
                                ),
                            'bulk-warehouse-entries' =>
                                array(
                                    0 => 'bulk.warehouse-entries.index',
                                    1 => 'bulk.warehouse-entries.store,bulk.warehouse-entries.create,bulk.commodities.index',
                                    2 => 'bulk.warehouse-entries.create,bulk.warehouse-entries.batch-store,bulk.commodities.index',
                                    3 => 'bulk.warehouse-entries.show,bulk.warehouse-entries.count.detail,bulk.warehouse-entries.request.count',
                                    4 => 'bulk.commodities.index,bulk.warehouse-entries.update,bulk.warehouse-entries.edit',
                                    5 => 'bulk.commodities.index,bulk.home.warehouse-entries.update-before-shipping,bulk.warehouse-entries.edit',
                                    6 => 'bulk.warehouse-entries.change-state',
                                    7 => 'bulk.warehouse-entries.print',
                                    8 => 'bulk.warehouse-entries.destroy,bulk.warehouse-entries.spread-batch-delete',
                                ),
                            'reutrn-plan-commodities' =>
                                array(
                                    0 => 'return-plan.commodities.store,return-plan.commodities.batch-store,return-plan.commodities.create',
                                    1 => 'return-plan.commodities.index',
                                    2 => 'return-plan.commodities.show',
                                    3 => 'return-plan.commodities.show,return-plan.commodities.update,return-plan.commodities.edit',
                                    4 => 'return-plan.commodities.print',
                                    5 => 'return-plan.commodities.discard',
                                    6 => 'return-plan.commodities.change-type',
                                    7 => 'return-plan.commodities.destroy',
                                ),
                            'bulk-warehouse-commodities' =>
                                array(
                                    0 => 'bulk.warehouse-commodities',
                                ),
                        ),
                ),
        );
        foreach ($bodyList as $body) {
            $userEmployee = factory(UserEmployee::class)->create(['user_id' => 80000]);
            /**
             * url = /home/user-employees/487972004780183552
             * method = PATCH
             * body = [{"name":"\u6d4b\u8bd5\u5b50\u8d26\u53f7\u4e00","username":"sub_test_1","status":true,"permissions":{"messages":["home.messages.index","home.messages.mark-all-as-read,home.messages.read-all-new,home.messages.read-all,home.messages.read-all-batch","home.messages.show"],"commodities":["home.commodities.index","home.commodities.store,home.commodities.create","home.commodities.batch-store,home.commodities.create","home.commodities.show","home.commodities.update,home.commodities.edit","home.commodities.enable","home.commodities.print","home.commodities.change-type"],"bulk-commodity-discard":["bulk.commodities.index,bulk.commodity-discard.create","bulk.commodity-discard.index","bulk.commodity-discard.update","bulk.commodity-discard.confirm"],"reutrn-plan-commodities":["return-plan.commodities.store,return-plan.commodities.batch-store,return-plan.commodities.create","return-plan.commodities.index","return-plan.commodities.show","return-plan.commodities.show,return-plan.commodities.update,return-plan.commodities.edit","return-plan.commodities.print","return-plan.commodities.discard","return-plan.commodities.change-type","return-plan.commodities.destroy"]}},{"name":"fu","username":"123456","status":true,"password":"123456","permissions":{"accounts":["home.account.change-password"],"employees":["home.user-employees.index","home.user-employees.store,home.user-employees.create","home.user-employees.show,home.user-employees.update,home.user-employees.edit","home.user-employees.show","home.user-employees.destroy"],"bulk-index":["bulk.index"],"warehouses":["home.warehouse-address.set-default"],"commodities":["home.commodities.index","home.commodities.store,home.commodities.create","home.commodities.batch-store,home.commodities.create","home.commodities.show","home.commodities.update,home.commodities.edit","home.commodities.enable","home.commodities.print","home.commodities.change-type"],"reutrn-plan":["return-plan.index","bulk.commodities.index,return-plan.return-plan-entries.store,return-plan.return-plan-entries.batch-store,return-plan.return-plan-entries.create","return-plan.return-plan-entries.index","return-plan.return-plan-entries.show","bulk.commodities.index,return-plan.return-plan-entries.show,return-plan.return-plan-entries.update,return-plan.return-plan-entries.edit","return-plan.return-plan-entries.confirm","return-plan.return-plan-entries.batch-confirm","return-plan.return-plan-entries.destroy"],"direct-orders":["home.direct-orders.create,home.shipping-channels.all,home.shipping-channels.index,home.commodities.index,home.outbound-orders.store,home.outbound-orders.batch-store"],"return-orders":["home.return-orders.store,home.return-orders.create,home.shipping-channels.all,home.shipping-channels.index,home.commodities.index","home.return-orders.create,home.shipping-channels.all,home.shipping-channels.index,home.return-orders.batch-store","home.return-orders.index","home.return-orders.show","home.return-orders.show,home.return-orders.update,home.return-orders.edit,home.shipping-channels.all,home.shipping-channels.index,home.commodities.index","home.return-orders.confirm","home.shipping-orders.update-order-manually,home.shipping-orders.edit-order-manually","home.return-orders.destroy"],"inventory-logs":["home.inventory-logs.index"],"outbound-orders":["home.outbound-orders.create,home.shipping-channels.all,home.shipping-channels.index,home.commodities.index,home.outbound-orders.store","home.outbound-orders.create,home.shipping-channels.all,home.shipping-channels.index,home.outbound-orders.batch-store","home.shipping-channels.all,home.outbound-orders.index,home.outbound-orders.stock-out-index","home.outbound-orders.show","home.outbound-orders.show,home.outbound-orders.edit,home.outbound-orders.update,home.shipping-channels.all,home.shipping-channels.index,home.commodities.index","home.outbound-orders.confirm,home.outbound-orders.batch-confirm,home.outbound-orders.spread-batch-confirm","home.outbound-orders.cancel-confirm,home.outbound-orders.batch-confirm","home.outbound-orders.duplicate","home.outbound-orders.destroy,home.outbound-orders.batch-delete,home.outbound-orders.spread-batch-delete"],"support-tickets":["home.support-tickets.index","home.support-tickets.choose-category,home.support-tickets.store,home.support-tickets.create","home.support-tickets.show","home.support-tickets.close,home.support-tickets.reopen,home.support-tickets.reply,home.support-tickets.show,home.support-tickets.update,home.support-tickets.edit"],"bulk-commodities":["bulk.commodities.index","bulk.commodities.store,bulk.commodities.create","bulk.commodities.batch-store,bulk.commodities.create","bulk.commodities.show","bulk.commodities.show,bulk.commodities.update,bulk.commodities.edit","home.commodities.enable","bulk.commodities.print","bulk.commodities.change-type","bulk.commodities.discard","bulk.commodities.destroy","bulk.commodities.enable","bulk.commodities.add-barcodes","bulk.commodities.storage-records"],"warehouse-entries":["home.warehouse-entries.index","home.commodities.index,home.warehouse-entries.store,home.warehouse-entries.create","home.warehouse-entries.batch-store,home.warehouse-entries.create","home.warehouse-entries.detail,home.warehouse-entries.show","home.commodities.index,home.warehouse-entries.update,home.warehouse-entries.edit","home.commodities.index,home.warehouse-entries.update-before-shipping,home.warehouse-entries.edit","home.warehouse-entries.change-state","home.warehouse-entries.print","home.warehouse-entries.destroy","home.warehouse-entries.spread-batch-delete"],"reutrn-plan-errors":["return-plan.errors.store,return-plan.errors.create","return-plan.errors.index","return-plan.errors.show","return-plan.errors.show,return-plan.errors.update,return-plan.errors.edit","return-plan.errors.destroy"],"bulk-outbound-orders":["bulk.outbound-orders.store,bulk.outbound-orders.batch-store,bulk.outbound-orders.create,bulk.commodities.index,bulk.amazon-warehouses","bulk.outbound-orders.index","bulk.outbound-orders.show","bulk.commodities.index,bulk.amazon-warehouses,bulk.outbound-orders.show,bulk.outbound-orders.update,bulk.outbound-orders.destroy,bulk.outbound-orders.edit","bulk.outbound-orders.remark-save,bulk.outbound-orders.remark-edit","bulk.outbound-orders.change-state,bulk.outbound-orders.spread-batch-confir","bulk.outbound-orders.destroy,bulk.outbound-orders.spread-batch-delete","bulk.outbound-orders.upload-packing-slip,bulk.outbound-orders.get-packing-slip","bulk.outbound-orders.export-sub-boxes","bulk.outbound-order-delivery.address-edit,bulk.outbound-order-delivery.address-save","bulk.outbound-order-delivery-boxes.store,bulk.outbound-order-delivery-boxes.create","bulk.outbound-order-delivery-boxes.index","bulk.outbound-order-delivery-boxes.show","bulk.outbound-order-delivery-boxes.update,bulk.outbound-order-delivery-boxes.edit","bulk.outbound-order-delivery-boxes.destroy","bulk.outbound-order-deliveries.index,bulk.outbound-order-deliveries.store,bulk.outbound-order-deliveries.create,bulk.outbound-order-deliveries.show,bulk.outbound-order-deliveries.update,bulk.outbound-order-deliveries.destroy,bulk.outbound-order-deliveries.edit","bulk.outbound-order-deliveries.update-slip","bulk.outbound-order-deliveries.batch-edit-tracking,bulk.outbound-order-deliveries.batch-upload-tracking"],"warehouse-commodities":["home.warehouse-commodities.index","home.warehouse-commodities.batch"],"bulk-commodity-discard":["bulk.commodities.index,bulk.commodity-discard.create","bulk.commodity-discard.index","bulk.commodity-discard.update","bulk.commodity-discard.confirm"],"bulk-warehouse-entries":["bulk.warehouse-entries.index","bulk.warehouse-entries.store,bulk.warehouse-entries.create,bulk.commodities.index","bulk.warehouse-entries.create,bulk.warehouse-entries.batch-store,bulk.commodities.index","bulk.warehouse-entries.show,bulk.warehouse-entries.count.detail,bulk.warehouse-entries.request.count","bulk.commodities.index,bulk.warehouse-entries.update,bulk.warehouse-entries.edit","bulk.commodities.index,bulk.home.warehouse-entries.update-before-shipping,bulk.warehouse-entries.edit","bulk.warehouse-entries.change-state","bulk.warehouse-entries.print","bulk.warehouse-entries.destroy,bulk.warehouse-entries.spread-batch-delete"],"reutrn-plan-commodities":["return-plan.commodities.store,return-plan.commodities.batch-store,return-plan.commodities.create","return-plan.commodities.index","return-plan.commodities.show","return-plan.commodities.show,return-plan.commodities.update,return-plan.commodities.edit","return-plan.commodities.print","return-plan.commodities.discard","return-plan.commodities.change-type","return-plan.commodities.destroy"],"bulk-warehouse-commodities":["bulk.warehouse-commodities"]}}]
             */
            $response = $this->json('PATCH', 'home/user-employees/' . $userEmployee->id, $body);
            $response->assertStatus(200);
        }
    }
}
