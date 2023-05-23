<?php

namespace Tests\Feature\Service\Charge\Manager;

use App\BulkStorageBoxItem;
use App\BulkWarehousesPutCommodityBatch;
use App\Helper;
use App\RangeMatcher;
use App\Services\Charge\Manager\BulkPutCommodityBatchManager;
use App\Warehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class BulkPutCommodityBatchManagerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function testGetStorageCharge()
    {
        $this->mockUserPanel([]);
        $item = factory(BulkStorageBoxItem::class)->create();
        dd($item);
        $batch = factory(BulkWarehousesPutCommodityBatch::class)->create([
            'commodity_id' => $item->commodity_id,
        ]);
        factory(Warehouse::class)->create(['id' => 1]);
        $batchManager = new BulkPutCommodityBatchManager($batch);
        $batchManager->setMeta(['warehouse_id' => 1]);
        dd($batchManager->getStorageCharge());
    }
}
