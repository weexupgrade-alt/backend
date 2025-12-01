<?php

namespace Tests\Feature\Http\Controllers\Traits;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use Tests\FeatureTestCase;

class WarehouseEntriesControllerTest extends FeatureTestCase
{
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

    private function createInboundOrderWithCommodity(Commodity $commodity, array $overrides = []): InboundOrder
    {
        $entry = factory(InboundOrder::class)->create(array_merge([
            'user_id' => $commodity->user_id,
            'warehouse_id' => 1,
        ], $overrides));

        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);

        factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
        ]);

        return $entry;
    }
}
