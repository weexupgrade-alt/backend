<?php

namespace Http\Controllers\Admin\WarehouseEntriesControllerTest;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class DoPutAwayStorageTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;
    // 方便登陆
    use SignIn;
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }
}