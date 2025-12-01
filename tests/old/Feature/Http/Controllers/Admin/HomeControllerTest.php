<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\Manifest;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/HomeController.php
 */
class HomeControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    protected $user;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * @return void
     */
    public function testSubmitDhlManifest()
    {
        $bodyList = array(
            0 =>
                array(
                    'orderIds' => 'user_id:82793:active',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/submit-dhl-manifest
             * method = POST
             * body = [{"orderIds":"user_id:82793:active"}]
             */
            $response = $this->adminSignIn()->json('POST', 'admin/submit-dhl-manifest', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testSubmitDhlManifestWithOrderIds()
    {
        $order = $this->createDHLOrder('DHL_PARCEL_INT_DIRECT_PLT', 20, "CA", 'V3MV3M');
        $order->dhl_packing_id = 'test-packing-id-1';
        $order->dhl_packing_request_id = 'test-dhl_packing_request_id-1';
        $order->dhl_packing_is_closeout = false;
        $order->save();

        $order1 = $this->createDHLOrder('DHL_PARCEL_INT_DIRECT_PLT', 30, "CA", 'V3MV3N');
        $order1->dhl_packing_id = 'test-packing-id-2';
        $order1->dhl_packing_request_id = 'test-dhl_packing_request_id-2';
        $order1->dhl_packing_is_closeout = false;
        $order1->save();

        $order2 = $this->createDHLOrder('DHL_PARCEL_INT_DIRECT_PLT', 40, "CA", 'V3MV3O');
        $order2->dhl_packing_id = 'test-packing-id-3';
        $order2->dhl_packing_request_id = 'test-dhl_packing_request_id-3';
        $order2->dhl_packing_is_closeout = false;
        $order2->save();

        \Mockery::mock('alias:App\Services\Internal\Logistics\Dhl')
            ->shouldReceive('getManifests')
            ->once()
            ->andReturn([
                'failed' => [
                    $order2->dhl_packing_id . $order2->dhl_packing_request_id
                ],
                'success' => [
                    $order->dhl_packing_id . $order->dhl_packing_request_id
                ],
                'manifested' => [
                    $order1->dhl_packing_id . $order1->dhl_packing_request_id
                ],
                'url' => ['http://mocked-url.com/mock-manifest.pdf']
            ]);

        $mockManifest = \Mockery::mock(Manifest::class)->makePartial();
        $mockManifest->shouldAllowMockingProtectedMethods();
        $this->app->instance(Manifest::class, $mockManifest);

        $response = $this->adminSignIn()->json('POST', 'admin/submit-dhl-manifest', [
            'orderIds' => "{$order->orderId}\n{$order1->orderId}"
        ]);
        $response->assertStatus(200);

        $this->assertTrue($order->refresh()->dhl_packing_is_closeout);
        $this->assertTrue($order1->refresh()->dhl_packing_is_closeout);
        $this->assertNotTrue($order2->refresh()->dhl_packing_is_closeout);

        \Mockery::close();
    }

    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin', $body);
            $response->assertStatus(200);
        }
    }

    public function testRevisionable()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680582233555',
                    'perPage' => '50',
                    'page' => '1',
                    'queryModelId' => '483481596582825984',
                ),
            1 =>
                array(
                    'g' => '1682267583569',
                    'perPage' => '50',
                    'page' => '1',
                    'queryModelId' => '41',
                    'y' => '2022',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/revisionable
             * method = GET
             * body = [{"g":"1680582233555","perPage":"50","page":"1","queryModelId":"483481596582825984"},{"g":"1682267583569","perPage":"50","page":"1","queryModelId":"41","y":"2022"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/revisionable', $body);
            $response->assertStatus(200);
        }
    }


    private function createDHLOrder($shippingChannelKey, $weight, $country, $postalCode = null)
    {
        $orderData = [
            'warehouse_id' => 1,
            'label_image_url' => '',
            'user_id' => $this->user->id,
            'state' => 'draft',
        ];
        $order = factory(OutboundOrder::class)->create(array_merge($orderData, [
            'shipping_channel_key' => $shippingChannelKey,
        ]));
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'weight' => $weight,
            'length' => 10,
            'width' => 10,
            'height' => 10,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_type' => OutboundOrder::class,
            'orderable_id' => $order->id,
            'country' => $country,
            'postal_code' => $postalCode ?: '123456',
        ]);
        return $order;
    }
}
