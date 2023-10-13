<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\ReturnOrder;
use App\Warehouse;
use App\WarehousesStorage;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery\MockInterface;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/OrderItemsController.php
 */
class OrderItemsControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }
}
