<?php

namespace Tests\Feature;

use App\BulkCommodity;
use App\BulkWarehouseStorage;
use Tests\TestCase;
use Illuminate\Foundation\Testing\WithoutMiddleware;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class BulkWarehouseStorageTest extends TestCase
{
    use DatabaseMigrations;

    public function testInit()
    {
        $this->assertEquals(30, BulkWarehouseStorage::query()->count());
    }

    public function testPutAway()
    {
        $commodity = factory(BulkCommodity::class)->create();
    }
}
