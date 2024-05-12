<?php

namespace Tests\Unit\Models;

use App\Commodity;
use App\Services\Notify\Feishu;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Redis;
use Tests\FeatureTestCase;

class CommodityTest extends FeatureTestCase
{
    use WithFaker;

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
        foreach ($update as $key => $value) {
            $lockKey = sprintf(Commodity::PROPERTY_WATCH_LOCK_KEY, $commodity->id, $key, 1, $value);
            $this->assertEquals(1, Redis::get($lockKey));
            $this->assertEquals($value, $commodity->$key);
        }
    }
    public function testCommodityCreateProertyNotify()
    {
        // 新建商品，不通知,若推送了通知，这里会报错
        $user = User::first();
        $this->signIn($user)->postJson(route('home.commodities.store'), [
            'SKU' => 'COMMODITYSKU',
            'declareChineseName' => '中文名',
            'declareEnglishName' => 'english name',
            'category_id' => $this->faker->randomElement(config('commodity_categories'))['id'],
            'declareValue' => 1,
            'weight' => 1,
            'length' => 1,
            'width' => 1,
            'height' => 1,
        ])->assertStatus(200);
    }
}
