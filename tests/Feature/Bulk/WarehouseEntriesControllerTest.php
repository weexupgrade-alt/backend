<?php

namespace Tests\Feature\Bulk;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class WarehouseEntriesControllerTest extends FeatureTestCase
{
    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $user->email_verify = 1;
        $user->confirmed_clause = true;
        $user->save();

        $this->user = $user;
        factory(BulkCommodity::class)->createMany([
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE001',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE002',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE003',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE004',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE005',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE006',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE007',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE008',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE009',
                'state' => 'disabled',
            ]
        ]);
    }

    /**
     * 查询大宗库存 - 成功
     * @test
     * @group feature/bulk
     */
    public function testGetBulkWarehouseCommoditiesSuccess()
    {
        $response = $this->signIn($this->user)->get(
            route('bulk.warehouse-commodities', [
                'barCode'       => 'BARCODE_001',
                'categoryId'    => 1,
                'isEnabled'     => true,
                'warehouseId'   => 1,
                'userId'        => $this->user->id,
            ])
        );

        $response->assertStatus(200);
    }

    /**
     * 测试大宗头程列表， FilterZeroBoxEntry 这个参数
     * 结合 isTransport , 应当能过滤掉那些所有 box 都发完的头程
     */
    public function testFilterZeroBoxEntry()
    {
        $entry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => $this->user->id,
            'is_transport' => true,
            'warehouse_id' => 1,
        ]);
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);
        factory(BulkWarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
            'order_id' => $order->id // 假设已经被前面的订单发走了
        ]);

        // 当没有过滤条件时，应当能看到这个头程
        $response = $this->signIn($this->user)->get(route('bulk.warehouse-entries.index'));
        $response->assertSee($entry->entryId);

        // 当过滤 is_transport 时，应当看这个头程
        $response = $this->signIn($this->user)->get(route('bulk.warehouse-entries.index', [
            'isTransport' => true,
        ]));
        $response->assertSee($entry->entryId);

        // 当过滤 is_transport + filterZeroBoxEntry 时，应当看不到这个头程
        $response = $this->signIn($this->user)->get(route('bulk.warehouse-entries.index', [
            'isTransport' => true,
            'filterZeroBoxEntry' => true
        ]));
        $response->assertDontSee($entry->entryId);
    }
}
