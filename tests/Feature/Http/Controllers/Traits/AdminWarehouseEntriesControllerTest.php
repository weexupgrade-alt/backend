<?php

namespace Tests\Feature\Http\Controllers\Traits;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use Tests\FeatureTestCase;

class AdminWarehouseEntriesControllerTest extends FeatureTestCase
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

        $response = $this->adminSignIn()
            ->get(route('admin.warehouse-entries.index', [
                'warehouseId' => 1,
            ]));

        $response->assertSee((string)$recentEntry->id)
            ->assertDontSee((string)$oldEntry->id);
    }

    public function testIndexWhenSkuFilterNotLimited3Months(): void
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => 'SKU-SEARCH-ADMIN-01',
        ]);
        $oldEntry = $this->createInboundOrderWithCommodity($commodity, [
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()
            ->get(route('admin.warehouse-entries.index', [
                'warehouseId' => 1,
                'multiSkuOrBarCode' => $commodity->SKU,
            ]));

        $response->assertSee((string)$oldEntry->id);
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

