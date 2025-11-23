<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\Commodity;
use App\CommodityDiscard;
use Tests\FeatureTestCase;

class CommodityDiscardControllerTest extends FeatureTestCase
{
    public function testIndexWhenNoFilterLimited3Months(): void
    {
        $recentCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $recentDiscard = $this->createCommodityDiscard($recentCommodity);

        $oldCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $oldDiscard = $this->createCommodityDiscard($oldCommodity, [
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $response = $this->signIn($this->user)->get(route('home.commodity-discard.index', [
            'warehouseId' => 1,
        ]));

        $response->assertOk();
        $ids = collect($response->json('data.data'))
            ->pluck('id')
            ->map(fn($id) => (string)$id)
            ->all();
        $this->assertContains((string)$recentDiscard->id, $ids);
        $this->assertNotContains((string)$oldDiscard->id, $ids);
    }

    public function testIndexWhenSkuFilterNotLimited3Months(): void
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => 'DISCARD-SKU-001',
        ]);
        $oldDiscard = $this->createCommodityDiscard($commodity, [
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $response = $this->signIn($this->user)->get(route('home.commodity-discard.index', [
            'warehouseId' => 1,
            'multiSkuOrBarCode' => $commodity->SKU,
        ]));

        $response->assertOk();
        $ids = collect($response->json('data.data'))
            ->pluck('id')
            ->map(fn($id) => (string)$id)
            ->all();
        $this->assertContains((string)$oldDiscard->id, $ids);
    }

    private function createCommodityDiscard(Commodity $commodity, array $overrides = []): CommodityDiscard
    {
        return factory(CommodityDiscard::class)->create(array_merge([
            'commodity_id' => $commodity->id,
            'user_id' => $commodity->user_id,
            'warehouse_id' => 1,
        ], $overrides));
    }
}
