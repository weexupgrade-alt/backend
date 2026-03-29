<?php

namespace Tests\Feature\Http\Controllers\Traits;

use App\Commodity;
use App\CommodityWarehouse;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\InboundOrderWarehouseStorageBoxMap;
use App\InventoryLog;
use App\Models\InboundOrderStocktakeBox;
use App\PutawayWarehouseCommodityBatch;
use App\PutawayWarehouseStorageBatch;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Inbound\InboundOrderWriter;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Illuminate\Support\Facades\Http;
use Mockery\MockInterface;
use Tests\FeatureTestCase;

class WarehouseEntriesControllerTest extends FeatureTestCase
{
    protected Commodity $commodity1;

    public function setUp(): void
    {
        parent::setUp();

        $this->commodity1 = factory(Commodity::class)->create();
    }

    public function testIndexWhenNoFilterLimited3Months(): void
    {
        $recentCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $recentEntry = $this->createInboundOrderWithCommodity($recentCommodity);

        $oldCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $oldEntry = $this->createInboundOrderWithCommodity($oldCommodity, [
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $response = $this->signIn($this->user)->get(route('home.warehouse-entries.index', [
            'warehouseId' => 1,
        ]));

        $response->assertOk();
        $ids = collect($response->json('data.data'))
            ->pluck('id')
            ->map(fn($id) => (string)$id)
            ->all();
        $this->assertContains((string)$recentEntry->id, $ids);
        $this->assertNotContains((string)$oldEntry->id, $ids);
    }

    public function testIndexWhenSkuFilterNotLimited3Months(): void
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => 'HOME-SKU-SEARCH-01',
        ]);
        $oldEntry = $this->createInboundOrderWithCommodity($commodity, [
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $response = $this->signIn($this->user)->get(route('home.warehouse-entries.index', [
            'warehouseId' => 1,
            'multiSkuOrBarCode' => $commodity->SKU,
        ]));

        $response->assertOk();
        $ids = collect($response->json('data.data'))
            ->pluck('id')
            ->map(fn($id) => (string)$id)
            ->all();
        $this->assertContains((string)$oldEntry->id, $ids);
    }

    /**
     * Home 端打印：file-service 返回 url 时接口 200
     */
    public function testPrintSuccess():void
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' =>$this->user->id,
        ]);
        $inboundOrder = $this->createInboundOrderWithCommodity($commodity, [
            'state' => InboundOrder::STATE_CONFIRMED,
        ]);

        Http::fake([
            '*v1/pdf/warehouse-entry-print*' => Http::response(['url' => 'https://test.pdf'], 200),
        ]);

        $response = $this->signIn($this->user)->get(route('home.warehouse-entries.print', [
            'id' => $inboundOrder->id,
            'type' => '100*150',
        ]));

        $response->assertOk()->assertJson([
            'data' => [
                'url' => 'https://test.pdf',
            ],
        ]);
        $freshOrder = $inboundOrder->fresh();
        $this->assertEquals('https://test.pdf', $freshOrder->pdf_url['100*150']);
    }

    private function createInboundOrderWithCommodity(Commodity $commodity, array $entryOverrides = []): InboundOrder
    {
        $inboundOrder = factory(InboundOrder::class)->create(array_merge([
            'user_id' => $commodity->user_id,
            'warehouse_id' => 1,
        ], $entryOverrides));

        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $inboundOrder->id,
        ]);

        factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
        ]);

        return $inboundOrder;
    }
}
