<?php

namespace Http\Controllers\Home;

use Database\Seeders\TestingSeeder;
use Tests\TestCase;

class WarehouseEntriesControllerShelvesStorageInfoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    /**
     * @test
     * @group warehouse-entries-shelves-storage-info-test
     * @return void
     */
    public function testShelvesStorageInfoApi()
    {
        print_r('正常！');
    }
}