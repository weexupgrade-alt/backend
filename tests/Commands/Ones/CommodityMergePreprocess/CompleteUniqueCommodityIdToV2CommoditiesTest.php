<?php

namespace Tests\Commands\Ones\CommodityMergePreprocess;

use App\BulkCommodity;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class CompleteUniqueCommodityIdToV2CommoditiesTest extends FeatureTestCase
{
    use RefreshDatabase;

    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $user = User::query()->first();
        $this->user = $user;
    }

    public function testCompleteUniqueCommodityIdToV2Commodities()
    {
        // Insert test data into v2_commodities table
        $commodities = factory(BulkCommodity::class, 10)->create([
            'user_id' => $this->user->id
        ]);

        $deletedCommodities = factory(BulkCommodity::class, 10)->create([
            'user_id' => $this->user->id
        ]);

        // Run the artisan command
        $this->artisan('ones:commodityMergePreprocess:insert-unique-commodities')
             ->expectsOutput('Unique commodities and corresponding plans have been inserted successfully.')
             ->expectsOutput('No duplicate records found in unique_commodities.')
             ->assertExitCode(0);

        // Run the artisan command
        $this->artisan('ones:commodityMergePreprocess:complete-uniqueCommodityId-to-v2Commodities')
             ->expectsOutput('不存在有已完成处理计划 unique_commodity_id 为 null 的商品')
             ->assertExitCode(0);


        foreach ($deletedCommodities as $deletedCommodity) {
            $deletedCommodity->refresh();
            $this->assertNotNull($deletedCommodity->unique_commodity_id);
        }

        foreach ($commodities as $commodity) {
            $commodity->refresh();
            $this->assertNotNull($commodity->unique_commodity_id);
        }
    }
}
