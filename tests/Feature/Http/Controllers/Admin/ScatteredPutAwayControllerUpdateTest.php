<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\Assert;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/ScatteredPutAwayController.php
 */
class ScatteredPutAwayControllerUpdateTest extends FeatureTestCase
{
    use DatabaseTransactions;

    private int $userId = 80000;
    private int $warehouseId = 1;

    private string $uri = 'admin/scattered-put-away/%s';


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
    }

    /**
     * update 提交的JSON格式
     * @param int $mountedCount
     * @return array
     */
    private function formatGetUpdateBody(int $mountedCount)
    {
        $method = 'add';
        if ($mountedCount < 0) {
            $method = 'deduce';
        }
        return [
            'change-method' => $method,
            'quantity' => abs($mountedCount),
        ];
    }

}
