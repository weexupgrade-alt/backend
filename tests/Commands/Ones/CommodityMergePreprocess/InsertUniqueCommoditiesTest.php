<?php

namespace Tests\Commands\Ones\CommodityMergePreprocess;

use App\BulkCommodity;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class InsertUniqueCommoditiesTest extends FeatureTestCase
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

    // 一次性脚本，使命已完成，避免偶发不通过消耗时间，先注释掉
    // public function testInsertUniqueCommodities()
    // {
    //     // Insert test data into v2_commodities table
    //     $commodities = factory(BulkCommodity::class, 10)->create([
    //         'user_id' => $this->user->id
    //     ]);

    //     $deletedCommodities = factory(BulkCommodity::class, 10)->create([
    //         'user_id' => $this->user->id
    //     ]);

    //     // Run the artisan command
    //     $this->artisan('ones:commodityMergePreprocess:insert-unique-commodities')
    //          ->expectsOutput('Unique commodities and corresponding plans have been inserted successfully.')
    //          ->expectsOutput('No duplicate records found in unique_commodities.')
    //          ->assertExitCode(0);

    //     // Assert unique_commodities table has the expected data
    //     $this->assertDatabaseHas('unique_commodities', [
    //         'SKU' => $commodities[0]->SKU,
    //         'barCode' => $commodities[0]->barCode,
    //         'id' => $commodities[0]->id,
    //         'user_id' => $this->user->id
    //     ]);
    //     // Assert commodity_plans table has the expected data
    //     $this->assertDatabaseHas('commodity_plans', [
    //         'from_commodity_id' => $commodities[0]->id,
    //         'to_commodity_id' => $commodities[0]->id,
    //         'plan_type' => 'preserve',
    //         'user_id' => $this->user->id,
    //         'state' => 'processed'
    //     ]);


    //     // 已删除的商品也应该插入到唯一商品表
    //     $this->assertDatabaseHas('unique_commodities', [
    //         'SKU' => $deletedCommodities[0]->SKU,
    //         'barCode' => $deletedCommodities[0]->barCode,
    //         'id' => $deletedCommodities[0]->id,
    //         'user_id' => $this->user->id
    //     ]);
    //     // Assert commodity_plans table has the expected data
    //     $this->assertDatabaseHas('commodity_plans', [
    //         'from_commodity_id' => $deletedCommodities[0]->id,
    //         'to_commodity_id' => $deletedCommodities[0]->id,
    //         'plan_type' => 'preserve',
    //         'user_id' => $this->user->id,
    //         'state' => 'processed'
    //     ]);

    //     // Optionally, check the absence of duplicates
    //     $duplicates = DB::select(<<<EOF
    //         SELECT user_id, "SKU", COUNT(*) AS sku_count
    //         FROM public.unique_commodities
    //         GROUP BY user_id, "SKU"
    //         HAVING COUNT(*) > 1;
    //     EOF);
    //     $this->assertEquals(0, count($duplicates));
    // }
}
