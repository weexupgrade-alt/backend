<?php

namespace Tests\Feature;

use App\WarehouseEntry;
use Tests\TestCase;
use Illuminate\Foundation\Testing\WithoutMiddleware;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class WarehouseEntryControllerTest extends TestCase
{
    use DatabaseMigrations;

    public function testCreateWarehouseEntry()
    {
        $user = factory(\App\User::class)->create();

        $commodity1 = factory(\App\Commodity::class)->create([
            'user_id' => $user->id
        ]);

        $commodity2 = factory(\App\Commodity::class)->create([
            'user_id' => $user->id
        ]);

        $data = [
            'boxes' => [
                [
                    'box_id' => 'abc',
                    'items' => [
                        [
                            'count' => 10,
                            'id' => $commodity1->id
                        ]
                    ]
                ],
                [
                    'box_id' => 'def',
                    'items' => [
                        [
                            'count' => 5,
                            'id' => $commodity2->id
                        ]
                    ]
                ]
            ],
            'contact' => 'Chareice',
            'delivery' => 'ocean_shipping',
            'remark' => '备注',
            'selfDelivery' => true,
            'sender' => '发件人',
            'trackingNumber' => '12356',
            'zipCode' => '13434'
        ];

        $response = $this->actingAs($user)->json('POST', '/home/warehouse-entries', ['data' => $data]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('warehouse_entries', [
           'sender' => $data['sender'],
           'state' => 'shipping'
        ]);

        $entry = WarehouseEntry::first();
        $response = $this->actingAs($user)->json('GET', '/home/warehouse-entries/'.$entry->id);
        $response->assertStatus(200);
    }
}
