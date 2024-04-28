<?php

namespace Tests\Unit\Models;

use App\Commodity;
use App\Services\Notify\Feishu;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class CommodityTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    public function testCommodityChangeProertyNotify()
    {
        $this->mock(Feishu::class, function ($mock) {
            $mock->shouldReceive('sendNotifyText');
        });
        $commodity = factory(Commodity::class)->create([
            'SKU' => 'COMMODITYSKU',
            'weight' => 1,
            'length' => 1,
            'width' => 1,
            'height' => 1,
        ]);
        $update = [
            'weight' => 2,
            'length' => 2,
            'width' => 2,
            'height' => 2,
        ];
        $commodity->update($update);
        $this->assertEquals(2, $commodity->weight);
        $this->assertEquals(2, $commodity->length);
        $this->assertEquals(2, $commodity->width);
        $this->assertEquals(2, $commodity->height);
    }
}
