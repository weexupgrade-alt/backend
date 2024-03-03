<?php

namespace Tests\Http\Controllers\Api\V1;

use App\BulkCommodity;
use App\Commodity;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class BulkCommoditiesControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $this->user = User::find(80000);
        $this->user->api_token = str_random(10);
        $this->user->save();
    }

    /**
     * @group remove-like
     */
    public function testIndex()
    {
        $commodity = factory(BulkCommodity::class)->create(['user_id' => 80000]);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v1/bulk-commodities', [
            'erp_name' => User::ERP_MABANG,
            'name' => $commodity->declareChineseName
        ]);
        $response->assertStatus(200);
        $total = $response->json("total");
        $this->assertEquals(1, $total);

        //验证declareEnglishName
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v1/bulk-commodities', [
            'erp_name' => User::ERP_MABANG,
            'name' => $commodity->declareEnglishName
        ]);
        $response->assertStatus(200);
        $total = $response->json("total");
        $this->assertEquals(1, $total);
    }
}
