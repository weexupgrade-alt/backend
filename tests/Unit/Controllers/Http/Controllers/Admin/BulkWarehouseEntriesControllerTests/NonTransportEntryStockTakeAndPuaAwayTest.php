<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\BulkWarehouseEntriesControllerTests;

use App\BulkCommodity;
use App\BulkWarehouseStorage;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryError;
use App\User;
use App\WarehouseEntriesStocktake;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

/**
 * 大宗非转运头程：清点 和 上架 测试
 * todo: 需要实现 tests/Unit/Controllers/Http/Controllers/Admin/BulkWarehouseEntriesControllerTests/PutAwayTest.php 的测试用例
 * todo: 需要实现： tests/Feature/Http/Controllers/Admin/BulkWarehouseEntriesControllerTest.php doPutAway 的测试用例
 * todo: 需要实现： tests/Feature/Admin/BulkWarehouseEntriesControllerTest.php 的测试用例
 */
class NonTransportEntryStockTakeAndPuaAwayTest extends FeatureTestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->confirmed_clause = true;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
    }
}
