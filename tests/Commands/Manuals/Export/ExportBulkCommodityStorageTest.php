<?php

namespace Tests\Commands\Manuals\Export;

use App\BulkCommodity;
use App\BulkStorageBoxItem;
use App\StorageBox;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class ExportBulkCommodityStorageTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    private $user;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $user = User::query()->first();
        $this->user = $user;
    }



    public function testSave()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $storage = factory(WarehousesStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
        ]);
        $box = factory(StorageBox::class)->create([
            'container_id' => $storage->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $box->id,
        ]);

        $this->artisan('manuals:export:bulk-commodity-storage --agestart=1')->assertSuccessful();
    }
}
