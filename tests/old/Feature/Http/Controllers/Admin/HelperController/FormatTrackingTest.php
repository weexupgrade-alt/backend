<?php

namespace Tests\Feature\Http\Controllers\Admin\HelperController;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

class FormatTrackingTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 格式化 tracking_no
     * @test
     * @group feature/http/admin
     * @return void
     */
    public function testFormatTrackingSuccess()
    {
        $response = $this->adminSignIn()->json('GET', route('admin.helper.format-tracking'), ['trackingNo' => '1234567890123456789012345678901234']);
        $response->assertStatus(200);
        $response->assertExactJson([
            "data" =>  [
                "originalTrackingNo" => "1234567890123456789012345678901234",
                "formatedTrackingNo" => "345678901234",
                "result" => true,
                "extra" => "234567890123",
            ],
            "meta" => [],
            // @codingStandardsIgnoreLine
            "message" => "操作成功",
            "code" => 200
        ]);
    }
}
