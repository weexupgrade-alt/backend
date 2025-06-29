<?php

namespace Commands\Manuals\Check;

use App\Commodity;
use App\Console\Commands\Sys\Check\CheckContainerSupplyCommand;
use App\User;
use App\Warehouse;
use App\Helper;
use App\WarehouseStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Redis;
use Tests\FeatureTestCase;

class CheckContainerSupplyCommandTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
        $this->user = $user;
    }

    public function testHandle()
    {
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity1->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $commodity2 = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        Redis::hmset(Commodity::CONTAINER_SUPPLY_KEY, [
            "{$commodity1->id}-1" => time() - 86400, // 这个记录，应该发出推送
            "2-1" => time() + 100, // 这条记录，不应该发出推送
            "{$commodity2->id}-1" => time() - 100, // 这条记录，本应该发出推送，但没有流通区储位，则不推送
        ]);

        $this->artisan(CheckContainerSupplyCommand::class)->assertExitCode(0);

        // 校验日志
        $this->assertStringContainsString(
            "商品{$commodity1->barCode} 在仓库 1 自从转密集区发货后，已经有 24 小时还没有补货",
            file_get_contents(storage_path('logs/check-container-supply.log'))
        );
        // @codingStandardsIgnoreStart
        $this->assertStringNotContainsString(
            "商品 {$commodity2->id} 在仓库 1 的流通区储位在24小时内没有补货",
            file_get_contents(storage_path('logs/check-container-supply.log'))
        );
        $this->assertStringNotContainsString(
            "商品 2 在仓库 1 的流通区储位在24小时内没有补货",
            file_get_contents(storage_path('logs/check-container-supply.log'))
        );
        // @codingStandardsIgnoreEnd
        $this->assertEquals(1, Redis::hexists(Commodity::CONTAINER_SUPPLY_KEY, "{$commodity1->id}-1"));
        $this->assertEquals(0, Redis::hexists(Commodity::CONTAINER_SUPPLY_KEY, "{$commodity2->id}-1"));
        $this->assertEquals(0, Redis::hexists(Commodity::CONTAINER_SUPPLY_KEY, "2-1"));
    }
}
