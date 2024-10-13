<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\AdminUser;
use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\CommodityPlan;
use App\Http\Requests\Admin\WarehouseStorageTask\FinishCommodityRequest;
use App\Models\WarehouseStorageTask;
use App\UniqueCommodity;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Testing\Assert;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/CommoditiesController.php
 */
class CommoditiesControllerChangeTypeTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    private int $userId = 80000;
    private int $warehouseId = 1;

    private string $uri = 'home/commodities/%s/change-type';

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
        $this->user = User::where(['id' => $this->userId])->first();
        $this->withoutExceptionHandling();
    }
}
