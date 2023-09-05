<?php

namespace Tests\Feature\Http\Controllers\Admin;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/AdminRolesController.php
 */
class AdminRolesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(),
            1 =>
                array(
                    'g' => '1681358013702',
                    'perPage' => '50',
                    'page' => '1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/admin-roles
             * method = GET
             * body = [[],{"g":"1681358013702","perPage":"50","page":"1"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/admin-roles', $body);
            $response->assertStatus(200);
        }
    }

    public function testShow()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/admin-roles/1
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/admin-roles/1', $body);
            $response->assertStatus(200);
        }
    }

    public function testUpdate()
    {
        $bodyList = array(
            0 =>
                array(
                    'name' => 'CS_MANAGER',
                    'permissions' =>
                        array(
                            'AB1' =>
                                array(
                                    'tools' =>
                                        array(
                                            0 => 'admin.warehouse-address.set-default',
                                            1 => 'admin.warehouse-address.index',
                                            2 => 'admin.warehouse-address.show',
                                            3 => 'admin.packing-materials.index',
                                            4 => 'admin.packing-materials.show',
                                        ),
                                    'users' =>
                                        array(
                                            0 => 'admin.users.full-access',
                                            1 => 'admin.users.index',
                                            2 => 'admin.users.login',
                                        ),
                                    'accounts' =>
                                        array(),
                                    'messages' =>
                                        array(),
                                    'statistics' =>
                                        array(
                                            0 => 'admin.statistical-data.full-access',
                                            1 => 'admin.statistical-data.user-bills',
                                        ),
                                    'commodities' =>
                                        array(
                                            0 => 'admin.commodities.full-access',
                                            1 => 'admin.commodities.index',
                                            2 => 'admin.commodities.index.export-excel',
                                            3 => 'admin.commodities.show',
                                        ),
                                    'return-orders' =>
                                        array(
                                            0 => 'admin.return-orders.full-access',
                                            1 => 'admin.return-orders.index',
                                            2 => 'admin.return-orders.show,admin.order-items.show',
                                        ),
                                    'outbound-orders' =>
                                        array(
                                            0 => 'admin.outbound-orders.full-access',
                                            1 => 'admin.outbound-orders.index,admin.direct-orders.index',
                                            2 => 'admin.outbound-orders.show,admin.direct-orders.show',
                                            3 => 'admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert',
                                        ),
                                    'support-tickets' =>
                                        array(
                                            0 => 'admin.support-tickets.full-access',
                                            1 => 'admin.support-tickets.index',
                                            2 => 'admin.support-tickets.show',
                                            3 => 'admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update',
                                        ),
                                    'user-statements' =>
                                        array(
                                            0 => 'admin.user-statements.full-access',
                                            1 => 'admin.user-statements.index',
                                            2 => 'admin.user-statements.bill',
                                        ),
                                    'bulk-commodities' =>
                                        array(
                                            0 => 'admin.bulk-commodities.full-access',
                                            1 => 'admin.bulk-commodities.index',
                                            2 => 'admin.bulk-commodities.show',
                                            3 => 'admin.bulk-commodities.discard-records',
                                            4 => 'admin.bulk-commodities.storage-records',
                                        ),
                                    'return-plan-scan' =>
                                        array(),
                                    'warehouse-entries' =>
                                        array(
                                            0 => 'admin.warehouse-entries.full-access',
                                            1 => 'admin.warehouse-entries.index',
                                            2 => 'admin.warehouse-entries.show,admin.warehouse-entry-box-items.show',
                                            3 => 'admin.warehouse-entries.destroy',
                                            4 => 'admin.warehouse-entries.print',
                                        ),
                                    'warehouse-storages' =>
                                        array(
                                            0 => 'admin.warehouse-storages.full-access',
                                            1 => 'admin.inventory-logs.index',
                                            2 => 'admin.warehouse-commodities.index',
                                        ),
                                    'return-plan-entries' =>
                                        array(
                                            0 => 'admin.return-plan-entries.full-access',
                                            1 => 'admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show',
                                            2 => 'admin.return-plan-entry-errors.show',
                                            3 => 'admin.return-plan-entry-errors.index',
                                        ),
                                    'bulk-outbound-orders' =>
                                        array(
                                            0 => 'admin.bulk-outbound-orders.full-access',
                                            1 => 'admin.bulk-outbound-orders.index',
                                            2 => 'admin.bulk-outbound-orders.show',
                                            3 => 'admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state',
                                            4 => 'admin.bulk-outbound-orders.destroy',
                                            5 => 'admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels',
                                            6 => 'admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store',
                                            7 => 'admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update',
                                            8 => 'admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all',
                                            9 => 'admin.bulk-outbound-orders.index.export-excel',
                                        ),
                                    'outbound-orders-scan' =>
                                        array(),
                                    'bulk-warehouse-entries' =>
                                        array(
                                            0 => 'admin.bulk-warehouse-entries.full-access',
                                            1 => 'admin.bulk-warehouse-entries.index',
                                            2 => 'admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show',
                                            3 => 'admin.bulk-warehouse-entries.print',
                                            4 => 'admin.bulk-warehouse-entries.destroy',
                                        ),
                                    'bulk-warehouse-storages' =>
                                        array(
                                            0 => 'admin.checked.all',
                                            1 => 'admin.bulk-warehouse-storages.full-access',
                                            2 => 'admin.return-plan-entry-storage',
                                        ),
                                ),
                            'CA1' =>
                                array(
                                    'tools' =>
                                        array(
                                            0 => 'admin.warehouse-address.set-default',
                                            1 => 'admin.warehouse-address.index',
                                            2 => 'admin.warehouse-address.show',
                                            3 => 'admin.packing-materials.index',
                                            4 => 'admin.packing-materials.show',
                                        ),
                                    'users' =>
                                        array(
                                            0 => 'admin.users.full-access',
                                            1 => 'admin.users.index',
                                            2 => 'admin.users.login',
                                        ),
                                    'accounts' =>
                                        array(),
                                    'messages' =>
                                        array(),
                                    'statistics' =>
                                        array(
                                            0 => 'admin.statistical-data.full-access',
                                            1 => 'admin.statistical-data.user-bills',
                                        ),
                                    'commodities' =>
                                        array(
                                            0 => 'admin.commodities.full-access',
                                            1 => 'admin.commodities.index',
                                            2 => 'admin.commodities.index.export-excel',
                                            3 => 'admin.commodities.show',
                                        ),
                                    'return-orders' =>
                                        array(
                                            0 => 'admin.return-orders.full-access',
                                            1 => 'admin.return-orders.index',
                                            2 => 'admin.return-orders.show,admin.order-items.show',
                                        ),
                                    'outbound-orders' =>
                                        array(
                                            0 => 'admin.outbound-orders.full-access',
                                            1 => 'admin.outbound-orders.index,admin.direct-orders.index',
                                            2 => 'admin.outbound-orders.show,admin.direct-orders.show',
                                            3 => 'admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert',
                                            4 => 'admin.outbound-orders.destroy,admin.outbound-orders.spread-batch-delete,admin.direct-orders.destroy,admin.shipping-orders.edit-order-manually,admin.shipping-orders.update-order-manually',
                                        ),
                                    'support-tickets' =>
                                        array(
                                            0 => 'admin.support-tickets.full-access',
                                            1 => 'admin.support-tickets.index',
                                            2 => 'admin.support-tickets.show',
                                            3 => 'admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update',
                                        ),
                                    'user-statements' =>
                                        array(
                                            0 => 'admin.user-statements.full-access',
                                            1 => 'admin.user-statements.index',
                                            2 => 'admin.user-statements.bill',
                                        ),
                                    'bulk-commodities' =>
                                        array(
                                            0 => 'admin.bulk-commodities.full-access',
                                            1 => 'admin.bulk-commodities.index',
                                            2 => 'admin.bulk-commodities.show',
                                            3 => 'admin.bulk-commodities.discard-records',
                                            4 => 'admin.bulk-commodities.storage-records',
                                        ),
                                    'return-plan-scan' =>
                                        array(),
                                    'warehouse-entries' =>
                                        array(
                                            0 => 'admin.warehouse-entries.full-access',
                                            1 => 'admin.warehouse-entries.index',
                                            2 => 'admin.warehouse-entries.show,admin.warehouse-entry-box-items.show',
                                            3 => 'admin.warehouse-entries.destroy',
                                            4 => 'admin.warehouse-entries.print',
                                        ),
                                    'warehouse-storages' =>
                                        array(
                                            0 => 'admin.warehouse-storages.full-access',
                                            1 => 'admin.inventory-logs.index',
                                            2 => 'admin.warehouse-commodities.index',
                                        ),
                                    'return-plan-entries' =>
                                        array(
                                            0 => 'admin.return-plan-entries.full-access',
                                            1 => 'admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show',
                                            2 => 'admin.return-plan-entry-errors.show',
                                            3 => 'admin.return-plan-entry-errors.index',
                                        ),
                                    'bulk-outbound-orders' =>
                                        array(
                                            0 => 'admin.bulk-outbound-orders.full-access',
                                            1 => 'admin.bulk-outbound-orders.index',
                                            2 => 'admin.bulk-outbound-orders.show',
                                            3 => 'admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state',
                                            4 => 'admin.bulk-outbound-orders.destroy',
                                            5 => 'admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels',
                                            6 => 'admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store',
                                            7 => 'admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update',
                                            8 => 'admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all',
                                            9 => 'admin.bulk-outbound-orders.index.export-excel',
                                        ),
                                    'outbound-orders-scan' =>
                                        array(),
                                    'bulk-warehouse-entries' =>
                                        array(
                                            0 => 'admin.bulk-warehouse-entries.full-access',
                                            1 => 'admin.bulk-warehouse-entries.index',
                                            2 => 'admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show',
                                            3 => 'admin.bulk-warehouse-entries.print',
                                            4 => 'admin.bulk-warehouse-entries.destroy',
                                        ),
                                    'bulk-warehouse-storages' =>
                                        array(
                                            0 => 'admin.checked.all',
                                            1 => 'admin.bulk-warehouse-storages.full-access',
                                            2 => 'admin.return-plan-entry-storage',
                                            3 => 'admin.return-plan-entry-storage,admin.bulk-warehouse-commodities',
                                            4 => 'admin.bulk-warehouse-commodities',
                                        ),
                                ),
                            'CA2' =>
                                array(
                                    'tools' =>
                                        array(
                                            0 => 'admin.packing-materials.index',
                                            1 => 'admin.packing-materials.show',
                                            2 => 'admin.warehouse-address.index',
                                            3 => 'admin.warehouse-address.set-default',
                                            4 => 'admin.warehouse-address.show',
                                        ),
                                    'users' =>
                                        array(
                                            0 => 'admin.users.full-access',
                                            1 => 'admin.users.index',
                                            2 => 'admin.users.login',
                                        ),
                                    'accounts' =>
                                        array(),
                                    'messages' =>
                                        array(),
                                    'statistics' =>
                                        array(
                                            0 => 'admin.statistical-data.full-access',
                                            1 => 'admin.statistical-data.user-bills',
                                        ),
                                    'commodities' =>
                                        array(
                                            0 => 'admin.commodities.full-access',
                                            1 => 'admin.commodities.index',
                                            2 => 'admin.commodities.index.export-excel',
                                            3 => 'admin.commodities.show',
                                        ),
                                    'return-orders' =>
                                        array(
                                            0 => 'admin.return-orders.full-access',
                                            1 => 'admin.return-orders.index',
                                            2 => 'admin.return-orders.show,admin.order-items.show',
                                        ),
                                    'outbound-orders' =>
                                        array(
                                            0 => 'admin.outbound-orders.full-access',
                                            1 => 'admin.outbound-orders.index,admin.direct-orders.index',
                                            2 => 'admin.outbound-orders.show,admin.direct-orders.show',
                                            3 => 'admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert',
                                            4 => 'admin.outbound-orders.destroy,admin.direct-orders.destroy',
                                        ),
                                    'support-tickets' =>
                                        array(
                                            0 => 'admin.support-tickets.full-access',
                                            1 => 'admin.support-tickets.index',
                                            2 => 'admin.support-tickets.show',
                                            3 => 'admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update',
                                        ),
                                    'user-statements' =>
                                        array(
                                            0 => 'admin.user-statements.full-access',
                                            1 => 'admin.user-statements.index',
                                            2 => 'admin.user-statements.bill',
                                        ),
                                    'bulk-commodities' =>
                                        array(
                                            0 => 'admin.bulk-commodities.full-access',
                                            1 => 'admin.bulk-commodities.index',
                                            2 => 'admin.bulk-commodities.show',
                                        ),
                                    'return-plan-scan' =>
                                        array(),
                                    'warehouse-entries' =>
                                        array(
                                            0 => 'admin.warehouse-entries.full-access',
                                            1 => 'admin.warehouse-entries.index',
                                            2 => 'admin.warehouse-entries.show,admin.warehouse-entry-box-items.show',
                                            3 => 'admin.warehouse-entries.print',
                                            4 => 'admin.warehouse-entries.destroy',
                                        ),
                                    'warehouse-storages' =>
                                        array(
                                            0 => 'admin.warehouse-storages.full-access',
                                            1 => 'admin.inventory-logs.index',
                                            2 => 'admin.warehouse-commodities.index',
                                        ),
                                    'return-plan-entries' =>
                                        array(
                                            0 => 'admin.return-plan-entries.full-access',
                                            1 => 'admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show',
                                            2 => 'admin.return-plan-entry-errors.index',
                                            3 => 'admin.return-plan-entry-errors.show',
                                        ),
                                    'bulk-outbound-orders' =>
                                        array(
                                            0 => 'admin.bulk-outbound-orders.full-access',
                                            1 => 'admin.bulk-outbound-orders.index',
                                            2 => 'admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state',
                                            3 => 'admin.bulk-outbound-orders.destroy',
                                            4 => 'admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels',
                                            5 => 'admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store',
                                            6 => 'admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update',
                                            7 => 'admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all',
                                            8 => 'admin.bulk-outbound-orders.show',
                                        ),
                                    'outbound-orders-scan' =>
                                        array(
                                            0 => 'admin.outbound-orders.search,admin.scan-order.index,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert,admin.scan-order.confirm-weight,admin.scan-order.apply-packing-material,admin.scan-order.update',
                                        ),
                                    'bulk-warehouse-entries' =>
                                        array(
                                            0 => 'admin.bulk-warehouse-entries.full-access',
                                            1 => 'admin.bulk-warehouse-entries.index',
                                            2 => 'admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show',
                                            3 => 'admin.bulk-warehouse-entries.print',
                                            4 => 'admin.bulk-warehouse-entries.destroy',
                                        ),
                                    'bulk-warehouse-storages' =>
                                        array(
                                            0 => 'admin.bulk-warehouse-storages.full-access',
                                            1 => 'admin.return-plan-entry-storage',
                                        ),
                                ),
                            'GA1' =>
                                array(
                                    'tools' =>
                                        array(
                                            0 => 'admin.packing-materials.index',
                                            1 => 'admin.packing-materials.show',
                                            2 => 'admin.warehouse-address.index',
                                            3 => 'admin.warehouse-address.set-default',
                                            4 => 'admin.warehouse-address.show',
                                        ),
                                    'users' =>
                                        array(
                                            0 => 'admin.users.full-access',
                                            1 => 'admin.users.index',
                                            2 => 'admin.users.login',
                                        ),
                                    'accounts' =>
                                        array(),
                                    'messages' =>
                                        array(),
                                    'statistics' =>
                                        array(
                                            0 => 'admin.statistical-data.user-bills',
                                            1 => 'admin.statistical-data.full-access',
                                        ),
                                    'commodities' =>
                                        array(
                                            0 => 'admin.commodities.full-access',
                                            1 => 'admin.commodities.index',
                                            2 => 'admin.commodities.index.export-excel',
                                            3 => 'admin.commodities.show',
                                        ),
                                    'return-orders' =>
                                        array(
                                            0 => 'admin.return-orders.full-access',
                                            1 => 'admin.return-orders.index',
                                            2 => 'admin.return-orders.show,admin.order-items.show',
                                        ),
                                    'outbound-orders' =>
                                        array(
                                            0 => 'admin.outbound-orders.full-access',
                                            1 => 'admin.outbound-orders.index,admin.direct-orders.index',
                                            2 => 'admin.outbound-orders.show,admin.direct-orders.show',
                                            3 => 'admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert',
                                        ),
                                    'support-tickets' =>
                                        array(
                                            0 => 'admin.support-tickets.full-access',
                                            1 => 'admin.support-tickets.index',
                                            2 => 'admin.support-tickets.show',
                                            3 => 'admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update',
                                        ),
                                    'user-statements' =>
                                        array(
                                            0 => 'admin.user-statements.full-access',
                                            1 => 'admin.user-statements.index',
                                            2 => 'admin.user-statements.bill',
                                        ),
                                    'bulk-commodities' =>
                                        array(
                                            0 => 'admin.bulk-commodities.full-access',
                                            1 => 'admin.bulk-commodities.index',
                                            2 => 'admin.bulk-commodities.show',
                                        ),
                                    'return-plan-scan' =>
                                        array(),
                                    'warehouse-entries' =>
                                        array(
                                            0 => 'admin.warehouse-entries.full-access',
                                            1 => 'admin.warehouse-entries.index',
                                            2 => 'admin.warehouse-entries.show,admin.warehouse-entry-box-items.show',
                                            3 => 'admin.warehouse-entries.print',
                                            4 => 'admin.warehouse-entries.destroy',
                                        ),
                                    'warehouse-storages' =>
                                        array(
                                            0 => 'admin.warehouse-storages.full-access',
                                            1 => 'admin.inventory-logs.index',
                                            2 => 'admin.warehouse-commodities.index',
                                        ),
                                    'return-plan-entries' =>
                                        array(
                                            0 => 'admin.return-plan-entries.full-access',
                                            1 => 'admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show',
                                            2 => 'admin.return-plan-entry-errors.index',
                                            3 => 'admin.return-plan-entry-errors.show',
                                        ),
                                    'bulk-outbound-orders' =>
                                        array(
                                            0 => 'admin.bulk-outbound-orders.full-access',
                                            1 => 'admin.bulk-outbound-orders.index',
                                            2 => 'admin.bulk-outbound-orders.show',
                                            3 => 'admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state',
                                            4 => 'admin.bulk-outbound-orders.destroy',
                                            5 => 'admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels',
                                            6 => 'admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store',
                                            7 => 'admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update',
                                            8 => 'admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all',
                                        ),
                                    'outbound-orders-scan' =>
                                        array(
                                            0 => 'admin.outbound-orders.search,admin.scan-order.index,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert,admin.scan-order.confirm-weight,admin.scan-order.apply-packing-material,admin.scan-order.update',
                                        ),
                                    'bulk-warehouse-entries' =>
                                        array(
                                            0 => 'admin.bulk-warehouse-entries.full-access',
                                            1 => 'admin.bulk-warehouse-entries.index',
                                            2 => 'admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show',
                                            3 => 'admin.bulk-warehouse-entries.print',
                                        ),
                                    'bulk-warehouse-storages' =>
                                        array(
                                            0 => 'admin.checked.all',
                                            1 => 'admin.bulk-warehouse-storages.full-access',
                                            2 => 'admin.return-plan-entry-storage',
                                        ),
                                ),
                            'IL1' =>
                                array(
                                    'tools' =>
                                        array(
                                            0 => 'admin.packing-materials.index',
                                            1 => 'admin.packing-materials.show',
                                            2 => 'admin.warehouse-address.index',
                                            3 => 'admin.warehouse-address.set-default',
                                            4 => 'admin.warehouse-address.show',
                                        ),
                                    'users' =>
                                        array(
                                            0 => 'admin.users.full-access',
                                            1 => 'admin.users.index',
                                            2 => 'admin.users.login',
                                        ),
                                    'accounts' =>
                                        array(),
                                    'messages' =>
                                        array(),
                                    'statistics' =>
                                        array(
                                            0 => 'admin.statistical-data.full-access',
                                            1 => 'admin.statistical-data.user-bills',
                                        ),
                                    'commodities' =>
                                        array(
                                            0 => 'admin.commodities.full-access',
                                            1 => 'admin.commodities.index',
                                            2 => 'admin.commodities.index.export-excel',
                                            3 => 'admin.commodities.show',
                                        ),
                                    'return-orders' =>
                                        array(
                                            0 => 'admin.return-orders.full-access',
                                            1 => 'admin.return-orders.index',
                                            2 => 'admin.return-orders.show,admin.order-items.show',
                                        ),
                                    'outbound-orders' =>
                                        array(
                                            0 => 'admin.outbound-orders.full-access',
                                            1 => 'admin.outbound-orders.index,admin.direct-orders.index',
                                            2 => 'admin.outbound-orders.show,admin.direct-orders.show',
                                            3 => 'admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert',
                                            4 => 'admin.outbound-orders.destroy,admin.direct-orders.destroy',
                                        ),
                                    'support-tickets' =>
                                        array(
                                            0 => 'admin.support-tickets.full-access',
                                            1 => 'admin.support-tickets.index',
                                            2 => 'admin.support-tickets.show',
                                            3 => 'admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update',
                                        ),
                                    'user-statements' =>
                                        array(
                                            0 => 'admin.user-statements.full-access',
                                            1 => 'admin.user-statements.index',
                                            2 => 'admin.user-statements.bill',
                                        ),
                                    'bulk-commodities' =>
                                        array(
                                            0 => 'admin.bulk-commodities.full-access',
                                            1 => 'admin.bulk-commodities.index',
                                            2 => 'admin.bulk-commodities.show',
                                            3 => 'admin.bulk-commodities.storage-records',
                                            4 => 'admin.bulk-commodities.discard-records',
                                        ),
                                    'return-plan-scan' =>
                                        array(),
                                    'warehouse-entries' =>
                                        array(
                                            0 => 'admin.warehouse-entries.full-access',
                                            1 => 'admin.warehouse-entries.index',
                                            2 => 'admin.warehouse-entries.show,admin.warehouse-entry-box-items.show',
                                            3 => 'admin.warehouse-entries.print',
                                            4 => 'admin.warehouse-entries.destroy',
                                        ),
                                    'warehouse-storages' =>
                                        array(
                                            0 => 'admin.warehouse-storages.full-access',
                                            1 => 'admin.inventory-logs.index',
                                            2 => 'admin.warehouse-commodities.index',
                                        ),
                                    'return-plan-entries' =>
                                        array(
                                            0 => 'admin.return-plan-entries.full-access',
                                            1 => 'admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show',
                                            2 => 'admin.return-plan-entry-errors.index',
                                            3 => 'admin.return-plan-entry-errors.show',
                                        ),
                                    'bulk-outbound-orders' =>
                                        array(
                                            0 => 'admin.bulk-outbound-orders.full-access',
                                            1 => 'admin.bulk-outbound-orders.index',
                                            2 => 'admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state',
                                            3 => 'admin.bulk-outbound-orders.destroy',
                                            4 => 'admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels',
                                            5 => 'admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store',
                                            6 => 'admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update',
                                            7 => 'admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all',
                                            8 => 'admin.bulk-outbound-orders.show',
                                            9 => 'admin.bulk-outbound-orders.index.export-excel',
                                        ),
                                    'outbound-orders-scan' =>
                                        array(
                                            0 => 'admin.outbound-orders.search,admin.scan-order.index,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert,admin.scan-order.confirm-weight,admin.scan-order.apply-packing-material,admin.scan-order.update',
                                        ),
                                    'bulk-warehouse-entries' =>
                                        array(
                                            0 => 'admin.bulk-warehouse-entries.full-access',
                                            1 => 'admin.bulk-warehouse-entries.index',
                                            2 => 'admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show',
                                            3 => 'admin.bulk-warehouse-entries.print',
                                            4 => 'admin.bulk-warehouse-entries.destroy',
                                        ),
                                    'bulk-warehouse-storages' =>
                                        array(
                                            0 => 'admin.bulk-warehouse-storages.full-access',
                                            1 => 'admin.return-plan-entry-storage',
                                            2 => 'admin.return-plan-entry-storage,admin.bulk-warehouse-commodities',
                                            3 => 'admin.bulk-warehouse-commodities',
                                        ),
                                ),
                            'NC1' =>
                                array(
                                    'tools' =>
                                        array(
                                            0 => 'admin.packing-materials.index',
                                            1 => 'admin.packing-materials.show',
                                            2 => 'admin.warehouse-address.index',
                                            3 => 'admin.warehouse-address.set-default',
                                            4 => 'admin.warehouse-address.show',
                                        ),
                                    'users' =>
                                        array(
                                            0 => 'admin.users.full-access',
                                            1 => 'admin.users.index',
                                            2 => 'admin.users.login',
                                        ),
                                    'accounts' =>
                                        array(),
                                    'messages' =>
                                        array(),
                                    'statistics' =>
                                        array(
                                            0 => 'admin.statistical-data.full-access',
                                            1 => 'admin.statistical-data.user-bills',
                                        ),
                                    'commodities' =>
                                        array(
                                            0 => 'admin.commodities.full-access',
                                            1 => 'admin.commodities.index',
                                            2 => 'admin.commodities.index.export-excel',
                                            3 => 'admin.commodities.show',
                                        ),
                                    'return-orders' =>
                                        array(
                                            0 => 'admin.return-orders.full-access',
                                            1 => 'admin.return-orders.index',
                                            2 => 'admin.return-orders.show,admin.order-items.show',
                                        ),
                                    'outbound-orders' =>
                                        array(
                                            0 => 'admin.outbound-orders.full-access',
                                            1 => 'admin.outbound-orders.index,admin.direct-orders.index',
                                            2 => 'admin.outbound-orders.show,admin.direct-orders.show',
                                            3 => 'admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert',
                                        ),
                                    'support-tickets' =>
                                        array(
                                            0 => 'admin.support-tickets.full-access',
                                            1 => 'admin.support-tickets.index',
                                            2 => 'admin.support-tickets.show',
                                            3 => 'admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update',
                                        ),
                                    'user-statements' =>
                                        array(
                                            0 => 'admin.user-statements.full-access',
                                            1 => 'admin.user-statements.index',
                                            2 => 'admin.user-statements.bill',
                                        ),
                                    'bulk-commodities' =>
                                        array(
                                            0 => 'admin.bulk-commodities.full-access',
                                            1 => 'admin.bulk-commodities.index',
                                            2 => 'admin.bulk-commodities.show',
                                            3 => 'admin.bulk-commodities.discard-records',
                                            4 => 'admin.bulk-commodities.storage-records',
                                        ),
                                    'return-plan-scan' =>
                                        array(),
                                    'warehouse-entries' =>
                                        array(
                                            0 => 'admin.warehouse-entries.full-access',
                                            1 => 'admin.warehouse-entries.index',
                                            2 => 'admin.warehouse-entries.show,admin.warehouse-entry-box-items.show',
                                            3 => 'admin.warehouse-entries.print',
                                            4 => 'admin.warehouse-entries.destroy',
                                        ),
                                    'warehouse-storages' =>
                                        array(
                                            0 => 'admin.warehouse-storages.full-access',
                                            1 => 'admin.inventory-logs.index',
                                            2 => 'admin.warehouse-commodities.index',
                                        ),
                                    'return-plan-entries' =>
                                        array(
                                            0 => 'admin.return-plan-entries.full-access',
                                            1 => 'admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show',
                                            2 => 'admin.return-plan-entry-errors.index',
                                            3 => 'admin.return-plan-entry-errors.show',
                                        ),
                                    'bulk-outbound-orders' =>
                                        array(
                                            0 => 'admin.bulk-outbound-orders.full-access',
                                            1 => 'admin.bulk-outbound-orders.index',
                                            2 => 'admin.bulk-outbound-orders.show',
                                            3 => 'admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state',
                                            4 => 'admin.bulk-outbound-orders.destroy',
                                            5 => 'admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels',
                                            6 => 'admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store',
                                            7 => 'admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update',
                                            8 => 'admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all',
                                            9 => 'admin.bulk-outbound-orders.index.export-excel',
                                        ),
                                    'outbound-orders-scan' =>
                                        array(),
                                    'bulk-warehouse-entries' =>
                                        array(
                                            0 => 'admin.bulk-warehouse-entries.full-access',
                                            1 => 'admin.bulk-warehouse-entries.index',
                                            2 => 'admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show',
                                            3 => 'admin.bulk-warehouse-entries.print',
                                        ),
                                    'bulk-warehouse-storages' =>
                                        array(
                                            0 => 'admin.checked.all',
                                            1 => 'admin.bulk-warehouse-storages.full-access',
                                            2 => 'admin.return-plan-entry-storage',
                                            3 => 'admin.return-plan-entry-storage,admin.bulk-warehouse-commodities',
                                            4 => 'admin.bulk-warehouse-commodities',
                                        ),
                                ),
                            'NY1' =>
                                array(
                                    'tools' =>
                                        array(
                                            0 => 'admin.warehouse-address.set-default',
                                            1 => 'admin.warehouse-address.index',
                                            2 => 'admin.warehouse-address.show',
                                            3 => 'admin.packing-materials.index',
                                            4 => 'admin.packing-materials.show',
                                        ),
                                    'users' =>
                                        array(
                                            0 => 'admin.users.full-access',
                                            1 => 'admin.users.index',
                                            2 => 'admin.users.login',
                                        ),
                                    'accounts' =>
                                        array(),
                                    'messages' =>
                                        array(),
                                    'statistics' =>
                                        array(
                                            0 => 'admin.statistical-data.full-access',
                                            1 => 'admin.statistical-data.user-bills',
                                        ),
                                    'commodities' =>
                                        array(
                                            0 => 'admin.commodities.full-access',
                                            1 => 'admin.commodities.index',
                                            2 => 'admin.commodities.index.export-excel',
                                            3 => 'admin.commodities.show',
                                        ),
                                    'return-orders' =>
                                        array(
                                            0 => 'admin.return-orders.full-access',
                                            1 => 'admin.return-orders.index',
                                            2 => 'admin.return-orders.show,admin.order-items.show',
                                        ),
                                    'outbound-orders' =>
                                        array(
                                            0 => 'admin.outbound-orders.full-access',
                                            1 => 'admin.outbound-orders.index,admin.direct-orders.index',
                                            2 => 'admin.outbound-orders.show,admin.direct-orders.show',
                                            3 => 'admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert',
                                        ),
                                    'support-tickets' =>
                                        array(
                                            0 => 'admin.support-tickets.full-access',
                                            1 => 'admin.support-tickets.index',
                                            2 => 'admin.support-tickets.show',
                                            3 => 'admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update',
                                        ),
                                    'user-statements' =>
                                        array(
                                            0 => 'admin.user-statements.full-access',
                                            1 => 'admin.user-statements.index',
                                            2 => 'admin.user-statements.bill',
                                        ),
                                    'bulk-commodities' =>
                                        array(
                                            0 => 'admin.bulk-commodities.full-access',
                                            1 => 'admin.bulk-commodities.index',
                                            2 => 'admin.bulk-commodities.show',
                                            3 => 'admin.bulk-commodities.discard-records',
                                            4 => 'admin.bulk-commodities.storage-records',
                                        ),
                                    'return-plan-scan' =>
                                        array(),
                                    'warehouse-entries' =>
                                        array(
                                            0 => 'admin.warehouse-entries.full-access',
                                            1 => 'admin.warehouse-entries.index',
                                            2 => 'admin.warehouse-entries.show,admin.warehouse-entry-box-items.show',
                                            3 => 'admin.warehouse-entries.destroy',
                                            4 => 'admin.warehouse-entries.print',
                                        ),
                                    'warehouse-storages' =>
                                        array(
                                            0 => 'admin.warehouse-storages.full-access',
                                            1 => 'admin.inventory-logs.index',
                                            2 => 'admin.warehouse-commodities.index',
                                        ),
                                    'return-plan-entries' =>
                                        array(
                                            0 => 'admin.return-plan-entries.full-access',
                                            1 => 'admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show',
                                            2 => 'admin.return-plan-entry-errors.show',
                                            3 => 'admin.return-plan-entry-errors.index',
                                        ),
                                    'bulk-outbound-orders' =>
                                        array(
                                            0 => 'admin.bulk-outbound-orders.full-access',
                                            1 => 'admin.bulk-outbound-orders.index',
                                            2 => 'admin.bulk-outbound-orders.show',
                                            3 => 'admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state',
                                            4 => 'admin.bulk-outbound-orders.destroy',
                                            5 => 'admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels',
                                            6 => 'admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store',
                                            7 => 'admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update',
                                            8 => 'admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all',
                                        ),
                                    'outbound-orders-scan' =>
                                        array(),
                                    'bulk-warehouse-entries' =>
                                        array(
                                            0 => 'admin.bulk-warehouse-entries.full-access',
                                            1 => 'admin.bulk-warehouse-entries.index',
                                            2 => 'admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show',
                                            3 => 'admin.bulk-warehouse-entries.print',
                                            4 => 'admin.bulk-warehouse-entries.destroy',
                                        ),
                                    'bulk-warehouse-storages' =>
                                        array(
                                            0 => 'admin.checked.all',
                                            1 => 'admin.bulk-warehouse-storages.full-access',
                                            2 => 'admin.return-plan-entry-storage',
                                        ),
                                ),
                            'ON1' =>
                                array(
                                    'tools' =>
                                        array(
                                            0 => 'admin.warehouse-address.set-default',
                                            1 => 'admin.warehouse-address.index',
                                            2 => 'admin.warehouse-address.show',
                                            3 => 'admin.packing-materials.index',
                                            4 => 'admin.packing-materials.show',
                                        ),
                                    'users' =>
                                        array(
                                            0 => 'admin.users.full-access',
                                            1 => 'admin.users.index',
                                            2 => 'admin.users.login',
                                        ),
                                    'accounts' =>
                                        array(),
                                    'messages' =>
                                        array(),
                                    'statistics' =>
                                        array(
                                            0 => 'admin.statistical-data.full-access',
                                            1 => 'admin.statistical-data.user-bills',
                                        ),
                                    'commodities' =>
                                        array(
                                            0 => 'admin.commodities.full-access',
                                            1 => 'admin.commodities.index',
                                            2 => 'admin.commodities.index.export-excel',
                                            3 => 'admin.commodities.show',
                                        ),
                                    'return-orders' =>
                                        array(
                                            0 => 'admin.return-orders.full-access',
                                            1 => 'admin.return-orders.index',
                                            2 => 'admin.return-orders.show,admin.order-items.show',
                                        ),
                                    'outbound-orders' =>
                                        array(
                                            0 => 'admin.outbound-orders.full-access',
                                            1 => 'admin.outbound-orders.index,admin.direct-orders.index',
                                            2 => 'admin.outbound-orders.show,admin.direct-orders.show',
                                            3 => 'admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert',
                                        ),
                                    'support-tickets' =>
                                        array(
                                            0 => 'admin.support-tickets.full-access',
                                            1 => 'admin.support-tickets.index',
                                            2 => 'admin.support-tickets.show',
                                            3 => 'admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update',
                                        ),
                                    'user-statements' =>
                                        array(
                                            0 => 'admin.user-statements.full-access',
                                            1 => 'admin.user-statements.index',
                                            2 => 'admin.user-statements.bill',
                                        ),
                                    'bulk-commodities' =>
                                        array(
                                            0 => 'admin.bulk-commodities.full-access',
                                            1 => 'admin.bulk-commodities.index',
                                            2 => 'admin.bulk-commodities.show',
                                            3 => 'admin.bulk-commodities.discard-records',
                                            4 => 'admin.bulk-commodities.storage-records',
                                        ),
                                    'return-plan-scan' =>
                                        array(),
                                    'warehouse-entries' =>
                                        array(
                                            0 => 'admin.warehouse-entries.full-access',
                                            1 => 'admin.warehouse-entries.index',
                                            2 => 'admin.warehouse-entries.show,admin.warehouse-entry-box-items.show',
                                            3 => 'admin.warehouse-entries.destroy',
                                            4 => 'admin.warehouse-entries.print',
                                        ),
                                    'warehouse-storages' =>
                                        array(
                                            0 => 'admin.warehouse-storages.full-access',
                                            1 => 'admin.inventory-logs.index',
                                            2 => 'admin.warehouse-commodities.index',
                                        ),
                                    'return-plan-entries' =>
                                        array(
                                            0 => 'admin.return-plan-entries.full-access',
                                            1 => 'admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show',
                                            2 => 'admin.return-plan-entry-errors.show',
                                            3 => 'admin.return-plan-entry-errors.index',
                                        ),
                                    'bulk-outbound-orders' =>
                                        array(
                                            0 => 'admin.bulk-outbound-orders.full-access',
                                            1 => 'admin.bulk-outbound-orders.index',
                                            2 => 'admin.bulk-outbound-orders.show',
                                            3 => 'admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state',
                                            4 => 'admin.bulk-outbound-orders.destroy',
                                            5 => 'admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels',
                                            6 => 'admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store',
                                            7 => 'admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update',
                                            8 => 'admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all',
                                        ),
                                    'outbound-orders-scan' =>
                                        array(),
                                    'bulk-warehouse-entries' =>
                                        array(
                                            0 => 'admin.bulk-warehouse-entries.full-access',
                                            1 => 'admin.bulk-warehouse-entries.index',
                                            2 => 'admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show',
                                            3 => 'admin.bulk-warehouse-entries.print',
                                        ),
                                    'bulk-warehouse-storages' =>
                                        array(
                                            0 => 'admin.checked.all',
                                            1 => 'admin.bulk-warehouse-storages.full-access',
                                            2 => 'admin.return-plan-entry-storage',
                                            3 => 'admin.return-plan-entry-storage,admin.bulk-warehouse-commodities',
                                            4 => 'admin.bulk-warehouse-commodities',
                                        ),
                                ),
                            'TX1' =>
                                array(
                                    'tools' =>
                                        array(
                                            0 => 'admin.warehouse-address.set-default',
                                            1 => 'admin.warehouse-address.index',
                                            2 => 'admin.warehouse-address.show',
                                            3 => 'admin.packing-materials.index',
                                            4 => 'admin.packing-materials.show',
                                        ),
                                    'users' =>
                                        array(
                                            0 => 'admin.users.full-access',
                                            1 => 'admin.users.index',
                                            2 => 'admin.users.login',
                                        ),
                                    'accounts' =>
                                        array(),
                                    'messages' =>
                                        array(),
                                    'statistics' =>
                                        array(
                                            0 => 'admin.statistical-data.full-access',
                                            1 => 'admin.statistical-data.user-bills',
                                        ),
                                    'commodities' =>
                                        array(
                                            0 => 'admin.commodities.full-access',
                                            1 => 'admin.commodities.index',
                                            2 => 'admin.commodities.index.export-excel',
                                            3 => 'admin.commodities.show',
                                        ),
                                    'return-orders' =>
                                        array(
                                            0 => 'admin.return-orders.full-access',
                                            1 => 'admin.return-orders.index',
                                            2 => 'admin.return-orders.show,admin.order-items.show',
                                        ),
                                    'outbound-orders' =>
                                        array(
                                            0 => 'admin.outbound-orders.full-access',
                                            1 => 'admin.outbound-orders.index,admin.direct-orders.index',
                                            2 => 'admin.outbound-orders.show,admin.direct-orders.show',
                                            3 => 'admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert',
                                        ),
                                    'support-tickets' =>
                                        array(
                                            0 => 'admin.support-tickets.full-access',
                                            1 => 'admin.support-tickets.index',
                                            2 => 'admin.support-tickets.show',
                                            3 => 'admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update',
                                        ),
                                    'user-statements' =>
                                        array(
                                            0 => 'admin.user-statements.full-access',
                                            1 => 'admin.user-statements.index',
                                            2 => 'admin.user-statements.bill',
                                        ),
                                    'bulk-commodities' =>
                                        array(
                                            0 => 'admin.bulk-commodities.full-access',
                                            1 => 'admin.bulk-commodities.index',
                                            2 => 'admin.bulk-commodities.show',
                                            3 => 'admin.bulk-commodities.discard-records',
                                            4 => 'admin.bulk-commodities.storage-records',
                                        ),
                                    'return-plan-scan' =>
                                        array(),
                                    'warehouse-entries' =>
                                        array(
                                            0 => 'admin.warehouse-entries.full-access',
                                            1 => 'admin.warehouse-entries.index',
                                            2 => 'admin.warehouse-entries.show,admin.warehouse-entry-box-items.show',
                                            3 => 'admin.warehouse-entries.destroy',
                                            4 => 'admin.warehouse-entries.print',
                                        ),
                                    'warehouse-storages' =>
                                        array(
                                            0 => 'admin.warehouse-storages.full-access',
                                            1 => 'admin.inventory-logs.index',
                                            2 => 'admin.warehouse-commodities.index',
                                        ),
                                    'return-plan-entries' =>
                                        array(
                                            0 => 'admin.return-plan-entries.full-access',
                                            1 => 'admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show',
                                            2 => 'admin.return-plan-entry-errors.show',
                                            3 => 'admin.return-plan-entry-errors.index',
                                        ),
                                    'bulk-outbound-orders' =>
                                        array(
                                            0 => 'admin.bulk-outbound-orders.full-access',
                                            1 => 'admin.bulk-outbound-orders.index',
                                            2 => 'admin.bulk-outbound-orders.show',
                                            3 => 'admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state',
                                            4 => 'admin.bulk-outbound-orders.destroy',
                                            5 => 'admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels',
                                            6 => 'admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store',
                                            7 => 'admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update',
                                            8 => 'admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all',
                                            9 => 'admin.bulk-outbound-orders.index.export-excel',
                                        ),
                                    'outbound-orders-scan' =>
                                        array(),
                                    'bulk-warehouse-entries' =>
                                        array(
                                            0 => 'admin.bulk-warehouse-entries.full-access',
                                            1 => 'admin.bulk-warehouse-entries.index',
                                            2 => 'admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show',
                                            3 => 'admin.bulk-warehouse-entries.print',
                                            4 => 'admin.bulk-warehouse-entries.destroy',
                                        ),
                                    'bulk-warehouse-storages' =>
                                        array(
                                            0 => 'admin.checked.all',
                                            1 => 'admin.bulk-warehouse-storages.full-access',
                                            2 => 'admin.return-plan-entry-storage',
                                        ),
                                ),
                            'TX2' =>
                                array(
                                    'tools' =>
                                        array(
                                            0 => 'admin.packing-materials.index',
                                            1 => 'admin.packing-materials.show',
                                            2 => 'admin.warehouse-address.index',
                                            3 => 'admin.warehouse-address.set-default',
                                            4 => 'admin.warehouse-address.show',
                                        ),
                                    'users' =>
                                        array(
                                            0 => 'admin.users.full-access',
                                            1 => 'admin.users.index',
                                            2 => 'admin.users.login',
                                        ),
                                    'accounts' =>
                                        array(),
                                    'messages' =>
                                        array(),
                                    'statistics' =>
                                        array(
                                            0 => 'admin.statistical-data.full-access',
                                            1 => 'admin.statistical-data.user-bills',
                                        ),
                                    'commodities' =>
                                        array(
                                            0 => 'admin.commodities.full-access',
                                            1 => 'admin.commodities.index',
                                            2 => 'admin.commodities.index.export-excel',
                                            3 => 'admin.commodities.show',
                                        ),
                                    'return-orders' =>
                                        array(
                                            0 => 'admin.return-orders.full-access',
                                            1 => 'admin.return-orders.index',
                                            2 => 'admin.return-orders.show,admin.order-items.show',
                                        ),
                                    'outbound-orders' =>
                                        array(
                                            0 => 'admin.outbound-orders.full-access',
                                            1 => 'admin.outbound-orders.index,admin.direct-orders.index',
                                            2 => 'admin.outbound-orders.show,admin.direct-orders.show',
                                            3 => 'admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert',
                                            4 => 'admin.outbound-orders.destroy,admin.direct-orders.destroy',
                                        ),
                                    'support-tickets' =>
                                        array(
                                            0 => 'admin.support-tickets.full-access',
                                            1 => 'admin.support-tickets.index',
                                            2 => 'admin.support-tickets.show',
                                            3 => 'admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update',
                                        ),
                                    'user-statements' =>
                                        array(
                                            0 => 'admin.user-statements.full-access',
                                            1 => 'admin.user-statements.index',
                                            2 => 'admin.user-statements.bill',
                                        ),
                                    'bulk-commodities' =>
                                        array(
                                            0 => 'admin.bulk-commodities.full-access',
                                            1 => 'admin.bulk-commodities.index',
                                            2 => 'admin.bulk-commodities.show',
                                        ),
                                    'return-plan-scan' =>
                                        array(),
                                    'warehouse-entries' =>
                                        array(
                                            0 => 'admin.warehouse-entries.full-access',
                                            1 => 'admin.warehouse-entries.index',
                                            2 => 'admin.warehouse-entries.show,admin.warehouse-entry-box-items.show',
                                            3 => 'admin.warehouse-entries.print',
                                            4 => 'admin.warehouse-entries.destroy',
                                        ),
                                    'warehouse-storages' =>
                                        array(
                                            0 => 'admin.warehouse-storages.full-access',
                                            1 => 'admin.inventory-logs.index',
                                            2 => 'admin.warehouse-commodities.index',
                                        ),
                                    'return-plan-entries' =>
                                        array(
                                            0 => 'admin.return-plan-entries.full-access',
                                            1 => 'admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show',
                                            2 => 'admin.return-plan-entry-errors.index',
                                            3 => 'admin.return-plan-entry-errors.show',
                                        ),
                                    'bulk-outbound-orders' =>
                                        array(
                                            0 => 'admin.bulk-outbound-orders.full-access',
                                            1 => 'admin.bulk-outbound-orders.index',
                                            2 => 'admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state',
                                            3 => 'admin.bulk-outbound-orders.destroy',
                                            4 => 'admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels',
                                            5 => 'admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store',
                                            6 => 'admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update',
                                            7 => 'admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all',
                                            8 => 'admin.bulk-outbound-orders.show',
                                        ),
                                    'outbound-orders-scan' =>
                                        array(
                                            0 => 'admin.outbound-orders.search,admin.scan-order.index,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert,admin.scan-order.confirm-weight,admin.scan-order.apply-packing-material,admin.scan-order.update',
                                        ),
                                    'bulk-warehouse-entries' =>
                                        array(
                                            0 => 'admin.bulk-warehouse-entries.full-access',
                                            1 => 'admin.bulk-warehouse-entries.index',
                                            2 => 'admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show',
                                            3 => 'admin.bulk-warehouse-entries.print',
                                            4 => 'admin.bulk-warehouse-entries.destroy',
                                        ),
                                    'bulk-warehouse-storages' =>
                                        array(
                                            0 => 'admin.bulk-warehouse-storages.full-access',
                                            1 => 'admin.return-plan-entry-storage',
                                            2 => 'admin.return-plan-entry-storage,admin.bulk-warehouse-commodities',
                                            3 => 'admin.bulk-warehouse-commodities',
                                        ),
                                ),
                            'WA1' =>
                                array(
                                    'tools' =>
                                        array(
                                            0 => 'admin.packing-materials.index',
                                            1 => 'admin.packing-materials.show',
                                            2 => 'admin.warehouse-address.index',
                                            3 => 'admin.warehouse-address.set-default',
                                            4 => 'admin.warehouse-address.show',
                                        ),
                                    'users' =>
                                        array(
                                            0 => 'admin.users.full-access',
                                            1 => 'admin.users.index',
                                            2 => 'admin.users.login',
                                        ),
                                    'accounts' =>
                                        array(),
                                    'messages' =>
                                        array(),
                                    'statistics' =>
                                        array(
                                            0 => 'admin.statistical-data.full-access',
                                            1 => 'admin.statistical-data.user-bills',
                                        ),
                                    'commodities' =>
                                        array(
                                            0 => 'admin.commodities.full-access',
                                            1 => 'admin.commodities.index',
                                            2 => 'admin.commodities.index.export-excel',
                                            3 => 'admin.commodities.show',
                                        ),
                                    'return-orders' =>
                                        array(
                                            0 => 'admin.return-orders.full-access',
                                            1 => 'admin.return-orders.index',
                                            2 => 'admin.return-orders.show,admin.order-items.show',
                                        ),
                                    'outbound-orders' =>
                                        array(
                                            0 => 'admin.outbound-orders.full-access',
                                            1 => 'admin.outbound-orders.index,admin.direct-orders.index',
                                            2 => 'admin.outbound-orders.show,admin.direct-orders.show',
                                            3 => 'admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert',
                                            4 => 'admin.outbound-orders.destroy,admin.direct-orders.destroy',
                                        ),
                                    'support-tickets' =>
                                        array(
                                            0 => 'admin.support-tickets.full-access',
                                            1 => 'admin.support-tickets.index',
                                            2 => 'admin.support-tickets.show',
                                            3 => 'admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update',
                                        ),
                                    'user-statements' =>
                                        array(
                                            0 => 'admin.user-statements.full-access',
                                            1 => 'admin.user-statements.index',
                                            2 => 'admin.user-statements.bill',
                                        ),
                                    'bulk-commodities' =>
                                        array(
                                            0 => 'admin.bulk-commodities.full-access',
                                            1 => 'admin.bulk-commodities.index',
                                            2 => 'admin.bulk-commodities.show',
                                        ),
                                    'return-plan-scan' =>
                                        array(),
                                    'warehouse-entries' =>
                                        array(
                                            0 => 'admin.warehouse-entries.full-access',
                                            1 => 'admin.warehouse-entries.index',
                                            2 => 'admin.warehouse-entries.show,admin.warehouse-entry-box-items.show',
                                            3 => 'admin.warehouse-entries.print',
                                            4 => 'admin.warehouse-entries.destroy',
                                        ),
                                    'warehouse-storages' =>
                                        array(
                                            0 => 'admin.warehouse-storages.full-access',
                                            1 => 'admin.inventory-logs.index',
                                            2 => 'admin.warehouse-commodities.index',
                                        ),
                                    'return-plan-entries' =>
                                        array(
                                            0 => 'admin.return-plan-entries.full-access',
                                            1 => 'admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show',
                                            2 => 'admin.return-plan-entry-errors.index',
                                            3 => 'admin.return-plan-entry-errors.show',
                                        ),
                                    'bulk-outbound-orders' =>
                                        array(
                                            0 => 'admin.bulk-outbound-orders.full-access',
                                            1 => 'admin.bulk-outbound-orders.index',
                                            2 => 'admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state',
                                            3 => 'admin.bulk-outbound-orders.destroy',
                                            4 => 'admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels',
                                            5 => 'admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store',
                                            6 => 'admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update',
                                            7 => 'admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all',
                                            8 => 'admin.bulk-outbound-orders.show',
                                        ),
                                    'outbound-orders-scan' =>
                                        array(
                                            0 => 'admin.outbound-orders.search,admin.scan-order.index,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert,admin.scan-order.confirm-weight,admin.scan-order.apply-packing-material,admin.scan-order.update',
                                        ),
                                    'bulk-warehouse-entries' =>
                                        array(
                                            0 => 'admin.bulk-warehouse-entries.full-access',
                                            1 => 'admin.bulk-warehouse-entries.index',
                                            2 => 'admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show',
                                            3 => 'admin.bulk-warehouse-entries.print',
                                            4 => 'admin.bulk-warehouse-entries.destroy',
                                        ),
                                    'bulk-warehouse-storages' =>
                                        array(
                                            0 => 'admin.bulk-warehouse-storages.full-access',
                                            1 => 'admin.return-plan-entry-storage',
                                            2 => 'admin.return-plan-entry-storage,admin.bulk-warehouse-commodities',
                                            3 => 'admin.bulk-warehouse-commodities',
                                        ),
                                ),
                        ),
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/admin-roles/10
             * method = PATCH
             * body = [{"name":"CS_MANAGER","permissions":{"AB1":{"tools":["admin.warehouse-address.set-default","admin.warehouse-address.index","admin.warehouse-address.show","admin.packing-materials.index","admin.packing-materials.show"],"users":["admin.users.full-access","admin.users.index","admin.users.login"],"accounts":[],"messages":[],"statistics":["admin.statistical-data.full-access","admin.statistical-data.user-bills"],"commodities":["admin.commodities.full-access","admin.commodities.index","admin.commodities.index.export-excel","admin.commodities.show"],"return-orders":["admin.return-orders.full-access","admin.return-orders.index","admin.return-orders.show,admin.order-items.show"],"outbound-orders":["admin.outbound-orders.full-access","admin.outbound-orders.index,admin.direct-orders.index","admin.outbound-orders.show,admin.direct-orders.show","admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert"],"support-tickets":["admin.support-tickets.full-access","admin.support-tickets.index","admin.support-tickets.show","admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update"],"user-statements":["admin.user-statements.full-access","admin.user-statements.index","admin.user-statements.bill"],"bulk-commodities":["admin.bulk-commodities.full-access","admin.bulk-commodities.index","admin.bulk-commodities.show","admin.bulk-commodities.discard-records","admin.bulk-commodities.storage-records"],"return-plan-scan":[],"warehouse-entries":["admin.warehouse-entries.full-access","admin.warehouse-entries.index","admin.warehouse-entries.show,admin.warehouse-entry-box-items.show","admin.warehouse-entries.destroy","admin.warehouse-entries.print"],"warehouse-storages":["admin.warehouse-storages.full-access","admin.inventory-logs.index","admin.warehouse-commodities.index"],"return-plan-entries":["admin.return-plan-entries.full-access","admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show","admin.return-plan-entry-errors.show","admin.return-plan-entry-errors.index"],"bulk-outbound-orders":["admin.bulk-outbound-orders.full-access","admin.bulk-outbound-orders.index","admin.bulk-outbound-orders.show","admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state","admin.bulk-outbound-orders.destroy","admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels","admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store","admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update","admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all","admin.bulk-outbound-orders.index.export-excel"],"outbound-orders-scan":[],"bulk-warehouse-entries":["admin.bulk-warehouse-entries.full-access","admin.bulk-warehouse-entries.index","admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show","admin.bulk-warehouse-entries.print","admin.bulk-warehouse-entries.destroy"],"bulk-warehouse-storages":["admin.checked.all","admin.bulk-warehouse-storages.full-access","admin.return-plan-entry-storage"]},"CA1":{"tools":["admin.warehouse-address.set-default","admin.warehouse-address.index","admin.warehouse-address.show","admin.packing-materials.index","admin.packing-materials.show"],"users":["admin.users.full-access","admin.users.index","admin.users.login"],"accounts":[],"messages":[],"statistics":["admin.statistical-data.full-access","admin.statistical-data.user-bills"],"commodities":["admin.commodities.full-access","admin.commodities.index","admin.commodities.index.export-excel","admin.commodities.show"],"return-orders":["admin.return-orders.full-access","admin.return-orders.index","admin.return-orders.show,admin.order-items.show"],"outbound-orders":["admin.outbound-orders.full-access","admin.outbound-orders.index,admin.direct-orders.index","admin.outbound-orders.show,admin.direct-orders.show","admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert","admin.outbound-orders.destroy,admin.outbound-orders.spread-batch-delete,admin.direct-orders.destroy,admin.shipping-orders.edit-order-manually,admin.shipping-orders.update-order-manually"],"support-tickets":["admin.support-tickets.full-access","admin.support-tickets.index","admin.support-tickets.show","admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update"],"user-statements":["admin.user-statements.full-access","admin.user-statements.index","admin.user-statements.bill"],"bulk-commodities":["admin.bulk-commodities.full-access","admin.bulk-commodities.index","admin.bulk-commodities.show","admin.bulk-commodities.discard-records","admin.bulk-commodities.storage-records"],"return-plan-scan":[],"warehouse-entries":["admin.warehouse-entries.full-access","admin.warehouse-entries.index","admin.warehouse-entries.show,admin.warehouse-entry-box-items.show","admin.warehouse-entries.destroy","admin.warehouse-entries.print"],"warehouse-storages":["admin.warehouse-storages.full-access","admin.inventory-logs.index","admin.warehouse-commodities.index"],"return-plan-entries":["admin.return-plan-entries.full-access","admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show","admin.return-plan-entry-errors.show","admin.return-plan-entry-errors.index"],"bulk-outbound-orders":["admin.bulk-outbound-orders.full-access","admin.bulk-outbound-orders.index","admin.bulk-outbound-orders.show","admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state","admin.bulk-outbound-orders.destroy","admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels","admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store","admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update","admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all","admin.bulk-outbound-orders.index.export-excel"],"outbound-orders-scan":[],"bulk-warehouse-entries":["admin.bulk-warehouse-entries.full-access","admin.bulk-warehouse-entries.index","admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show","admin.bulk-warehouse-entries.print","admin.bulk-warehouse-entries.destroy"],"bulk-warehouse-storages":["admin.checked.all","admin.bulk-warehouse-storages.full-access","admin.return-plan-entry-storage","admin.return-plan-entry-storage,admin.bulk-warehouse-commodities","admin.bulk-warehouse-commodities"]},"CA2":{"tools":["admin.packing-materials.index","admin.packing-materials.show","admin.warehouse-address.index","admin.warehouse-address.set-default","admin.warehouse-address.show"],"users":["admin.users.full-access","admin.users.index","admin.users.login"],"accounts":[],"messages":[],"statistics":["admin.statistical-data.full-access","admin.statistical-data.user-bills"],"commodities":["admin.commodities.full-access","admin.commodities.index","admin.commodities.index.export-excel","admin.commodities.show"],"return-orders":["admin.return-orders.full-access","admin.return-orders.index","admin.return-orders.show,admin.order-items.show"],"outbound-orders":["admin.outbound-orders.full-access","admin.outbound-orders.index,admin.direct-orders.index","admin.outbound-orders.show,admin.direct-orders.show","admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert","admin.outbound-orders.destroy,admin.direct-orders.destroy"],"support-tickets":["admin.support-tickets.full-access","admin.support-tickets.index","admin.support-tickets.show","admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update"],"user-statements":["admin.user-statements.full-access","admin.user-statements.index","admin.user-statements.bill"],"bulk-commodities":["admin.bulk-commodities.full-access","admin.bulk-commodities.index","admin.bulk-commodities.show"],"return-plan-scan":[],"warehouse-entries":["admin.warehouse-entries.full-access","admin.warehouse-entries.index","admin.warehouse-entries.show,admin.warehouse-entry-box-items.show","admin.warehouse-entries.print","admin.warehouse-entries.destroy"],"warehouse-storages":["admin.warehouse-storages.full-access","admin.inventory-logs.index","admin.warehouse-commodities.index"],"return-plan-entries":["admin.return-plan-entries.full-access","admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show","admin.return-plan-entry-errors.index","admin.return-plan-entry-errors.show"],"bulk-outbound-orders":["admin.bulk-outbound-orders.full-access","admin.bulk-outbound-orders.index","admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state","admin.bulk-outbound-orders.destroy","admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels","admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store","admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update","admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all","admin.bulk-outbound-orders.show"],"outbound-orders-scan":["admin.outbound-orders.search,admin.scan-order.index,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert,admin.scan-order.confirm-weight,admin.scan-order.apply-packing-material,admin.scan-order.update"],"bulk-warehouse-entries":["admin.bulk-warehouse-entries.full-access","admin.bulk-warehouse-entries.index","admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show","admin.bulk-warehouse-entries.print","admin.bulk-warehouse-entries.destroy"],"bulk-warehouse-storages":["admin.bulk-warehouse-storages.full-access","admin.return-plan-entry-storage"]},"GA1":{"tools":["admin.packing-materials.index","admin.packing-materials.show","admin.warehouse-address.index","admin.warehouse-address.set-default","admin.warehouse-address.show"],"users":["admin.users.full-access","admin.users.index","admin.users.login"],"accounts":[],"messages":[],"statistics":["admin.statistical-data.user-bills","admin.statistical-data.full-access"],"commodities":["admin.commodities.full-access","admin.commodities.index","admin.commodities.index.export-excel","admin.commodities.show"],"return-orders":["admin.return-orders.full-access","admin.return-orders.index","admin.return-orders.show,admin.order-items.show"],"outbound-orders":["admin.outbound-orders.full-access","admin.outbound-orders.index,admin.direct-orders.index","admin.outbound-orders.show,admin.direct-orders.show","admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert"],"support-tickets":["admin.support-tickets.full-access","admin.support-tickets.index","admin.support-tickets.show","admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update"],"user-statements":["admin.user-statements.full-access","admin.user-statements.index","admin.user-statements.bill"],"bulk-commodities":["admin.bulk-commodities.full-access","admin.bulk-commodities.index","admin.bulk-commodities.show"],"return-plan-scan":[],"warehouse-entries":["admin.warehouse-entries.full-access","admin.warehouse-entries.index","admin.warehouse-entries.show,admin.warehouse-entry-box-items.show","admin.warehouse-entries.print","admin.warehouse-entries.destroy"],"warehouse-storages":["admin.warehouse-storages.full-access","admin.inventory-logs.index","admin.warehouse-commodities.index"],"return-plan-entries":["admin.return-plan-entries.full-access","admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show","admin.return-plan-entry-errors.index","admin.return-plan-entry-errors.show"],"bulk-outbound-orders":["admin.bulk-outbound-orders.full-access","admin.bulk-outbound-orders.index","admin.bulk-outbound-orders.show","admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state","admin.bulk-outbound-orders.destroy","admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels","admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store","admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update","admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all"],"outbound-orders-scan":["admin.outbound-orders.search,admin.scan-order.index,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert,admin.scan-order.confirm-weight,admin.scan-order.apply-packing-material,admin.scan-order.update"],"bulk-warehouse-entries":["admin.bulk-warehouse-entries.full-access","admin.bulk-warehouse-entries.index","admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show","admin.bulk-warehouse-entries.print"],"bulk-warehouse-storages":["admin.checked.all","admin.bulk-warehouse-storages.full-access","admin.return-plan-entry-storage"]},"IL1":{"tools":["admin.packing-materials.index","admin.packing-materials.show","admin.warehouse-address.index","admin.warehouse-address.set-default","admin.warehouse-address.show"],"users":["admin.users.full-access","admin.users.index","admin.users.login"],"accounts":[],"messages":[],"statistics":["admin.statistical-data.full-access","admin.statistical-data.user-bills"],"commodities":["admin.commodities.full-access","admin.commodities.index","admin.commodities.index.export-excel","admin.commodities.show"],"return-orders":["admin.return-orders.full-access","admin.return-orders.index","admin.return-orders.show,admin.order-items.show"],"outbound-orders":["admin.outbound-orders.full-access","admin.outbound-orders.index,admin.direct-orders.index","admin.outbound-orders.show,admin.direct-orders.show","admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert","admin.outbound-orders.destroy,admin.direct-orders.destroy"],"support-tickets":["admin.support-tickets.full-access","admin.support-tickets.index","admin.support-tickets.show","admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update"],"user-statements":["admin.user-statements.full-access","admin.user-statements.index","admin.user-statements.bill"],"bulk-commodities":["admin.bulk-commodities.full-access","admin.bulk-commodities.index","admin.bulk-commodities.show","admin.bulk-commodities.storage-records","admin.bulk-commodities.discard-records"],"return-plan-scan":[],"warehouse-entries":["admin.warehouse-entries.full-access","admin.warehouse-entries.index","admin.warehouse-entries.show,admin.warehouse-entry-box-items.show","admin.warehouse-entries.print","admin.warehouse-entries.destroy"],"warehouse-storages":["admin.warehouse-storages.full-access","admin.inventory-logs.index","admin.warehouse-commodities.index"],"return-plan-entries":["admin.return-plan-entries.full-access","admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show","admin.return-plan-entry-errors.index","admin.return-plan-entry-errors.show"],"bulk-outbound-orders":["admin.bulk-outbound-orders.full-access","admin.bulk-outbound-orders.index","admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state","admin.bulk-outbound-orders.destroy","admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels","admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store","admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update","admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all","admin.bulk-outbound-orders.show","admin.bulk-outbound-orders.index.export-excel"],"outbound-orders-scan":["admin.outbound-orders.search,admin.scan-order.index,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert,admin.scan-order.confirm-weight,admin.scan-order.apply-packing-material,admin.scan-order.update"],"bulk-warehouse-entries":["admin.bulk-warehouse-entries.full-access","admin.bulk-warehouse-entries.index","admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show","admin.bulk-warehouse-entries.print","admin.bulk-warehouse-entries.destroy"],"bulk-warehouse-storages":["admin.bulk-warehouse-storages.full-access","admin.return-plan-entry-storage","admin.return-plan-entry-storage,admin.bulk-warehouse-commodities","admin.bulk-warehouse-commodities"]},"NC1":{"tools":["admin.packing-materials.index","admin.packing-materials.show","admin.warehouse-address.index","admin.warehouse-address.set-default","admin.warehouse-address.show"],"users":["admin.users.full-access","admin.users.index","admin.users.login"],"accounts":[],"messages":[],"statistics":["admin.statistical-data.full-access","admin.statistical-data.user-bills"],"commodities":["admin.commodities.full-access","admin.commodities.index","admin.commodities.index.export-excel","admin.commodities.show"],"return-orders":["admin.return-orders.full-access","admin.return-orders.index","admin.return-orders.show,admin.order-items.show"],"outbound-orders":["admin.outbound-orders.full-access","admin.outbound-orders.index,admin.direct-orders.index","admin.outbound-orders.show,admin.direct-orders.show","admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert"],"support-tickets":["admin.support-tickets.full-access","admin.support-tickets.index","admin.support-tickets.show","admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update"],"user-statements":["admin.user-statements.full-access","admin.user-statements.index","admin.user-statements.bill"],"bulk-commodities":["admin.bulk-commodities.full-access","admin.bulk-commodities.index","admin.bulk-commodities.show","admin.bulk-commodities.discard-records","admin.bulk-commodities.storage-records"],"return-plan-scan":[],"warehouse-entries":["admin.warehouse-entries.full-access","admin.warehouse-entries.index","admin.warehouse-entries.show,admin.warehouse-entry-box-items.show","admin.warehouse-entries.print","admin.warehouse-entries.destroy"],"warehouse-storages":["admin.warehouse-storages.full-access","admin.inventory-logs.index","admin.warehouse-commodities.index"],"return-plan-entries":["admin.return-plan-entries.full-access","admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show","admin.return-plan-entry-errors.index","admin.return-plan-entry-errors.show"],"bulk-outbound-orders":["admin.bulk-outbound-orders.full-access","admin.bulk-outbound-orders.index","admin.bulk-outbound-orders.show","admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state","admin.bulk-outbound-orders.destroy","admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels","admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store","admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update","admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all","admin.bulk-outbound-orders.index.export-excel"],"outbound-orders-scan":[],"bulk-warehouse-entries":["admin.bulk-warehouse-entries.full-access","admin.bulk-warehouse-entries.index","admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show","admin.bulk-warehouse-entries.print"],"bulk-warehouse-storages":["admin.checked.all","admin.bulk-warehouse-storages.full-access","admin.return-plan-entry-storage","admin.return-plan-entry-storage,admin.bulk-warehouse-commodities","admin.bulk-warehouse-commodities"]},"NY1":{"tools":["admin.warehouse-address.set-default","admin.warehouse-address.index","admin.warehouse-address.show","admin.packing-materials.index","admin.packing-materials.show"],"users":["admin.users.full-access","admin.users.index","admin.users.login"],"accounts":[],"messages":[],"statistics":["admin.statistical-data.full-access","admin.statistical-data.user-bills"],"commodities":["admin.commodities.full-access","admin.commodities.index","admin.commodities.index.export-excel","admin.commodities.show"],"return-orders":["admin.return-orders.full-access","admin.return-orders.index","admin.return-orders.show,admin.order-items.show"],"outbound-orders":["admin.outbound-orders.full-access","admin.outbound-orders.index,admin.direct-orders.index","admin.outbound-orders.show,admin.direct-orders.show","admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert"],"support-tickets":["admin.support-tickets.full-access","admin.support-tickets.index","admin.support-tickets.show","admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update"],"user-statements":["admin.user-statements.full-access","admin.user-statements.index","admin.user-statements.bill"],"bulk-commodities":["admin.bulk-commodities.full-access","admin.bulk-commodities.index","admin.bulk-commodities.show","admin.bulk-commodities.discard-records","admin.bulk-commodities.storage-records"],"return-plan-scan":[],"warehouse-entries":["admin.warehouse-entries.full-access","admin.warehouse-entries.index","admin.warehouse-entries.show,admin.warehouse-entry-box-items.show","admin.warehouse-entries.destroy","admin.warehouse-entries.print"],"warehouse-storages":["admin.warehouse-storages.full-access","admin.inventory-logs.index","admin.warehouse-commodities.index"],"return-plan-entries":["admin.return-plan-entries.full-access","admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show","admin.return-plan-entry-errors.show","admin.return-plan-entry-errors.index"],"bulk-outbound-orders":["admin.bulk-outbound-orders.full-access","admin.bulk-outbound-orders.index","admin.bulk-outbound-orders.show","admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state","admin.bulk-outbound-orders.destroy","admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels","admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store","admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update","admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all"],"outbound-orders-scan":[],"bulk-warehouse-entries":["admin.bulk-warehouse-entries.full-access","admin.bulk-warehouse-entries.index","admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show","admin.bulk-warehouse-entries.print","admin.bulk-warehouse-entries.destroy"],"bulk-warehouse-storages":["admin.checked.all","admin.bulk-warehouse-storages.full-access","admin.return-plan-entry-storage"]},"ON1":{"tools":["admin.warehouse-address.set-default","admin.warehouse-address.index","admin.warehouse-address.show","admin.packing-materials.index","admin.packing-materials.show"],"users":["admin.users.full-access","admin.users.index","admin.users.login"],"accounts":[],"messages":[],"statistics":["admin.statistical-data.full-access","admin.statistical-data.user-bills"],"commodities":["admin.commodities.full-access","admin.commodities.index","admin.commodities.index.export-excel","admin.commodities.show"],"return-orders":["admin.return-orders.full-access","admin.return-orders.index","admin.return-orders.show,admin.order-items.show"],"outbound-orders":["admin.outbound-orders.full-access","admin.outbound-orders.index,admin.direct-orders.index","admin.outbound-orders.show,admin.direct-orders.show","admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert"],"support-tickets":["admin.support-tickets.full-access","admin.support-tickets.index","admin.support-tickets.show","admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update"],"user-statements":["admin.user-statements.full-access","admin.user-statements.index","admin.user-statements.bill"],"bulk-commodities":["admin.bulk-commodities.full-access","admin.bulk-commodities.index","admin.bulk-commodities.show","admin.bulk-commodities.discard-records","admin.bulk-commodities.storage-records"],"return-plan-scan":[],"warehouse-entries":["admin.warehouse-entries.full-access","admin.warehouse-entries.index","admin.warehouse-entries.show,admin.warehouse-entry-box-items.show","admin.warehouse-entries.destroy","admin.warehouse-entries.print"],"warehouse-storages":["admin.warehouse-storages.full-access","admin.inventory-logs.index","admin.warehouse-commodities.index"],"return-plan-entries":["admin.return-plan-entries.full-access","admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show","admin.return-plan-entry-errors.show","admin.return-plan-entry-errors.index"],"bulk-outbound-orders":["admin.bulk-outbound-orders.full-access","admin.bulk-outbound-orders.index","admin.bulk-outbound-orders.show","admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state","admin.bulk-outbound-orders.destroy","admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels","admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store","admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update","admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all"],"outbound-orders-scan":[],"bulk-warehouse-entries":["admin.bulk-warehouse-entries.full-access","admin.bulk-warehouse-entries.index","admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show","admin.bulk-warehouse-entries.print"],"bulk-warehouse-storages":["admin.checked.all","admin.bulk-warehouse-storages.full-access","admin.return-plan-entry-storage","admin.return-plan-entry-storage,admin.bulk-warehouse-commodities","admin.bulk-warehouse-commodities"]},"TX1":{"tools":["admin.warehouse-address.set-default","admin.warehouse-address.index","admin.warehouse-address.show","admin.packing-materials.index","admin.packing-materials.show"],"users":["admin.users.full-access","admin.users.index","admin.users.login"],"accounts":[],"messages":[],"statistics":["admin.statistical-data.full-access","admin.statistical-data.user-bills"],"commodities":["admin.commodities.full-access","admin.commodities.index","admin.commodities.index.export-excel","admin.commodities.show"],"return-orders":["admin.return-orders.full-access","admin.return-orders.index","admin.return-orders.show,admin.order-items.show"],"outbound-orders":["admin.outbound-orders.full-access","admin.outbound-orders.index,admin.direct-orders.index","admin.outbound-orders.show,admin.direct-orders.show","admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert"],"support-tickets":["admin.support-tickets.full-access","admin.support-tickets.index","admin.support-tickets.show","admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update"],"user-statements":["admin.user-statements.full-access","admin.user-statements.index","admin.user-statements.bill"],"bulk-commodities":["admin.bulk-commodities.full-access","admin.bulk-commodities.index","admin.bulk-commodities.show","admin.bulk-commodities.discard-records","admin.bulk-commodities.storage-records"],"return-plan-scan":[],"warehouse-entries":["admin.warehouse-entries.full-access","admin.warehouse-entries.index","admin.warehouse-entries.show,admin.warehouse-entry-box-items.show","admin.warehouse-entries.destroy","admin.warehouse-entries.print"],"warehouse-storages":["admin.warehouse-storages.full-access","admin.inventory-logs.index","admin.warehouse-commodities.index"],"return-plan-entries":["admin.return-plan-entries.full-access","admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show","admin.return-plan-entry-errors.show","admin.return-plan-entry-errors.index"],"bulk-outbound-orders":["admin.bulk-outbound-orders.full-access","admin.bulk-outbound-orders.index","admin.bulk-outbound-orders.show","admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state","admin.bulk-outbound-orders.destroy","admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels","admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store","admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update","admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all","admin.bulk-outbound-orders.index.export-excel"],"outbound-orders-scan":[],"bulk-warehouse-entries":["admin.bulk-warehouse-entries.full-access","admin.bulk-warehouse-entries.index","admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show","admin.bulk-warehouse-entries.print","admin.bulk-warehouse-entries.destroy"],"bulk-warehouse-storages":["admin.checked.all","admin.bulk-warehouse-storages.full-access","admin.return-plan-entry-storage"]},"TX2":{"tools":["admin.packing-materials.index","admin.packing-materials.show","admin.warehouse-address.index","admin.warehouse-address.set-default","admin.warehouse-address.show"],"users":["admin.users.full-access","admin.users.index","admin.users.login"],"accounts":[],"messages":[],"statistics":["admin.statistical-data.full-access","admin.statistical-data.user-bills"],"commodities":["admin.commodities.full-access","admin.commodities.index","admin.commodities.index.export-excel","admin.commodities.show"],"return-orders":["admin.return-orders.full-access","admin.return-orders.index","admin.return-orders.show,admin.order-items.show"],"outbound-orders":["admin.outbound-orders.full-access","admin.outbound-orders.index,admin.direct-orders.index","admin.outbound-orders.show,admin.direct-orders.show","admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert","admin.outbound-orders.destroy,admin.direct-orders.destroy"],"support-tickets":["admin.support-tickets.full-access","admin.support-tickets.index","admin.support-tickets.show","admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update"],"user-statements":["admin.user-statements.full-access","admin.user-statements.index","admin.user-statements.bill"],"bulk-commodities":["admin.bulk-commodities.full-access","admin.bulk-commodities.index","admin.bulk-commodities.show"],"return-plan-scan":[],"warehouse-entries":["admin.warehouse-entries.full-access","admin.warehouse-entries.index","admin.warehouse-entries.show,admin.warehouse-entry-box-items.show","admin.warehouse-entries.print","admin.warehouse-entries.destroy"],"warehouse-storages":["admin.warehouse-storages.full-access","admin.inventory-logs.index","admin.warehouse-commodities.index"],"return-plan-entries":["admin.return-plan-entries.full-access","admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show","admin.return-plan-entry-errors.index","admin.return-plan-entry-errors.show"],"bulk-outbound-orders":["admin.bulk-outbound-orders.full-access","admin.bulk-outbound-orders.index","admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state","admin.bulk-outbound-orders.destroy","admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels","admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store","admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update","admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all","admin.bulk-outbound-orders.show"],"outbound-orders-scan":["admin.outbound-orders.search,admin.scan-order.index,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert,admin.scan-order.confirm-weight,admin.scan-order.apply-packing-material,admin.scan-order.update"],"bulk-warehouse-entries":["admin.bulk-warehouse-entries.full-access","admin.bulk-warehouse-entries.index","admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show","admin.bulk-warehouse-entries.print","admin.bulk-warehouse-entries.destroy"],"bulk-warehouse-storages":["admin.bulk-warehouse-storages.full-access","admin.return-plan-entry-storage","admin.return-plan-entry-storage,admin.bulk-warehouse-commodities","admin.bulk-warehouse-commodities"]},"WA1":{"tools":["admin.packing-materials.index","admin.packing-materials.show","admin.warehouse-address.index","admin.warehouse-address.set-default","admin.warehouse-address.show"],"users":["admin.users.full-access","admin.users.index","admin.users.login"],"accounts":[],"messages":[],"statistics":["admin.statistical-data.full-access","admin.statistical-data.user-bills"],"commodities":["admin.commodities.full-access","admin.commodities.index","admin.commodities.index.export-excel","admin.commodities.show"],"return-orders":["admin.return-orders.full-access","admin.return-orders.index","admin.return-orders.show,admin.order-items.show"],"outbound-orders":["admin.outbound-orders.full-access","admin.outbound-orders.index,admin.direct-orders.index","admin.outbound-orders.show,admin.direct-orders.show","admin.scan-order.uncharged,admin.outbound-orders.show,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert","admin.outbound-orders.destroy,admin.direct-orders.destroy"],"support-tickets":["admin.support-tickets.full-access","admin.support-tickets.index","admin.support-tickets.show","admin.support-tickets.change-status,admin.support-tickets.close,admin.support-tickets.reply,admin.support-tickets.edit,admin.support-tickets.update"],"user-statements":["admin.user-statements.full-access","admin.user-statements.index","admin.user-statements.bill"],"bulk-commodities":["admin.bulk-commodities.full-access","admin.bulk-commodities.index","admin.bulk-commodities.show"],"return-plan-scan":[],"warehouse-entries":["admin.warehouse-entries.full-access","admin.warehouse-entries.index","admin.warehouse-entries.show,admin.warehouse-entry-box-items.show","admin.warehouse-entries.print","admin.warehouse-entries.destroy"],"warehouse-storages":["admin.warehouse-storages.full-access","admin.inventory-logs.index","admin.warehouse-commodities.index"],"return-plan-entries":["admin.return-plan-entries.full-access","admin.return-plan-entries.list,admin.return-plan-entries.show-box,admin.return-plan-entries.show","admin.return-plan-entry-errors.index","admin.return-plan-entry-errors.show"],"bulk-outbound-orders":["admin.bulk-outbound-orders.full-access","admin.bulk-outbound-orders.index","admin.bulk-outbound-orders.edit,admin.bulk-outbound-orders.update,admin.bulk-outbound-orders.change-state","admin.bulk-outbound-orders.destroy","admin.bulk-outbound-orders.edit-tracking,admin.bulk-outbound-orders.get-label,admin.bulk-outbound-orders.get-labels","admin.bulk-outbound-orders.subBox,admin.bulk-delivery-boxes.create,admin.bulk-delivery-boxes.store","admin.bulk-delivery-boxes.edit,admin.bulk-delivery-boxes.update","admin.bulk-delivery-boxes.destroy,admin.bulk-outbound-order-delivery-boxes.delete-all","admin.bulk-outbound-orders.show"],"outbound-orders-scan":["admin.outbound-orders.search,admin.scan-order.index,admin.scan-order.batch-charge,admin.scan-order.charge,admin.scan-order.revert,admin.scan-order.confirm-weight,admin.scan-order.apply-packing-material,admin.scan-order.update"],"bulk-warehouse-entries":["admin.bulk-warehouse-entries.full-access","admin.bulk-warehouse-entries.index","admin.bulk-warehouse-entries.show,admin.bulk-warehouse-entry-box-items.show","admin.bulk-warehouse-entries.print","admin.bulk-warehouse-entries.destroy"],"bulk-warehouse-storages":["admin.bulk-warehouse-storages.full-access","admin.return-plan-entry-storage","admin.return-plan-entry-storage,admin.bulk-warehouse-commodities","admin.bulk-warehouse-commodities"]}}}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/admin-roles/1', $body);
            $response->assertStatus(200);
        }
    }
}
