<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\InboundOrder;
use App\InboundOrderReservation;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/ReservationController.php
 */
class ReservationControllerTest extends FeatureTestCase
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
        $bodyList = array(
            0 =>
                array(
                    'start' => '2023-04-03 04:00:00',
                    'end' => '2023-04-10 03:59:59',
                    'warehouse_id' => '3',
                    'entry_id' => 'sdfds',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/reservations
             * method = GET
             * body = [{"start":"2023-04-03 04:00:00","end":"2023-04-10 03:59:59","warehouse_id":"3","entry_id":null}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/reservations', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testStore()
    {
        $warehouseEntry = factory(InboundOrder::class)->create([
            'entryId' => 'BA823622303150001',
        ]);
        $bodyList = array(
            0 =>
                array(
                    'start_at' => '2023-04-07T19:00:00.000Z',
                    'end_at' => '2023-04-07T20:00:00.000Z',
                    'entryId' => $warehouseEntry->entryId,
                    'id' => null,
                    'note' => null,
                    'location' => 5,
                    'warehouse_id' => 2,
                    'state' => 'reserved',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/reservations
             * method = POST
             * body = [{"start_at":"2023-04-07T19:00:00.000Z","end_at":"2023-04-07T20:00:00.000Z","entryId":"BA823622303150001","id":null,"note":null,"location":5,"warehouse_id":2,"state":"reserved"}]
             */
            $response = $this->adminSignIn()->json('POST', 'admin/reservations', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testUpdate()
    {
        $reservation = factory(InboundOrderReservation::class)->create();
        $warehouseEntry = factory(InboundOrder::class)->create([
            'entryId' => 'A822652304090001',
        ]);
        $formData = [
            'id' => $reservation->id,
            'warehouse_id' => 3,
            'location' => '3',
            'note' => null,
            'entryId' => $warehouseEntry->entryId,
            'start_at' => '2023-04-10T12:00:00.000Z',
            'end_at' => '2023-04-10T13:00:00.000Z',
            'is_bulk' => false,
            'deleted_at' => null,
            'created_at' => '2023-04-10T13:32:22.000000Z',
            'updated_at' => '2023-04-10T13:32:22.000000Z',
            'reservable_id' => '485656288399855616',
            'reservable_type' => 'App\\InboundOrder',
            'reservable' => [
                    'id' => '485656288399855616',
                    'entryId' => 'A822652304090001',
                    'trackingNumber' => 'GAOU6315752',
                    'selfDelivery' => true,
                    'weight' => '0.00',
                    'delivery' => null,
                    'state' => 'on_shelves',
                    'sender' => null,
                    'address' => null,
                    'zipCode' => null,
                    'contact' => null,
                    'remark' => '备注：（装2个前成轮，2个后成轮，10个后变速器，10个轮盘，10付脚踏）',
                    'questionRemark' => null,
                    'user_id' => 82265,
                    'created_at' => '2023-04-09T03:52:50.000000Z',
                    'updated_at' => '2023-04-10T13:33:51.000000Z',
                    'deleted_at' => null,
                    'boxes_count' => null,
                    'warehouse_id' => 3,
                    'commercial_invoice_url' => null,
                    'packing_list_url' => null,
                    'customs_file_url' => null,
                    'entry_type' => 'full',
                    'is_official_shipper' => false,
                    'has_live_unloading_charge' => true,
                    'container_standard' => '40HQ',
                    'total_items_count' => 390,
                    'total_items_mounted_count' => 0,
                    'total_items_real_count' => 390,
                    'show_state' => 'on_shelves',
            ]
        ];

        $response = $this->adminSignIn()->json('PATCH', 'admin/reservations/' . $reservation->id, $formData);
        $response->assertStatus(200);

        $response = $this->adminSignIn()->json('PATCH', 'admin/reservations/' . $reservation->id + 1, $formData);
        $response->assertStatus(400);
        $this->assertStringContainsString("预约单不存在或已删除，不能执行该操作", $response->json('message'));

        $formData['entryId'] = 'A822652304090010';
        $response = $this->adminSignIn()->json('PATCH', 'admin/reservations/' . $reservation->id, $formData);
        $response->assertStatus(400);
        $this->assertStringContainsString("Can't found entry", $response->json('message'));
    }

    /**
     * @return void
     */
    public function testDestroy()
    {
        $reservation = factory(InboundOrderReservation::class)->create();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/reservations/486362772096028672
             * method = DELETE
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('DELETE', 'admin/reservations/' . $reservation->id, $body);
            $response->assertStatus(200);
        }

        $response = $this->adminSignIn()->json('DELETE', 'admin/reservations/' . $reservation->id + 1);
        $response->assertStatus(400);
        $response->assertJson([
            'message' => '预约单不存在，请核对',
        ]);
    }
}
