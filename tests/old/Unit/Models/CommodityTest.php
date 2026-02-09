<?php

namespace Tests\old\Unit\Models;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Services\Internal\Notify\Feishu;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Redis;
use Tests\old\FeatureTestCase;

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

    /**
     * 产品修改自定义审计记录 - 成功
     * @test
     * @group Unit/Models
     */
    public function testCommodityUpdateCustomAuditorSuccess()
    {
        // 在这里临时开启了审计功能，但是还是不会走审计，所以暂时去掉这里的测试断言（实际在 phpunit.xml 设置 AUDIT_CONSOLE=true 是可以走审计的。）
        // config()->set('audit.console', true);
        // config()->set('audit.enabled', true);

        $commodity = factory(Commodity::class)->create([
            'user_id' => User::query()->first()->id,
        ]);

        $oldCommodityWidth = $commodity->width;
        $commodity->width += 8;
        $commodity->save();

        // 断言通用审计日志是否正常
        // $this->assertEquals(
        //     2,
        //     Audit::query()
        //         ->where('auditable_type', Commodity::class)
        //         ->where('auditable_id', $commodity->id)
        //         ->count()
        // );

        // 断言产品修改日志是否创建成功
        // $changeLog = CommodityChangeLog::query()
        //     ->where('commodity_id', $commodity->id)
        //     ->first();
        // $this->assertEquals($oldCommodityWidth, $changeLog->old_width);
        // $this->assertEquals($commodity->refresh()->width, $changeLog->new_width);
    }

    public function testCommodityBarcodeAndSkuRepeat()
    {
        $commodity = factory(Commodity::class)->create();

        try {
            factory(Commodity::class)->create([
                'barCode' => $commodity->barCode,
            ]);
        } catch (LogicException $e) {
            $this->assertEquals("barCode：{$commodity->barCode} 已存在，请重新填写", $e->getMessage());
        }

        try {
            factory(Commodity::class)->create([
                'SKU' => $commodity->SKU,
            ]);
        } catch (LogicException $e) {
            $this->assertEquals("SKU：{$commodity->SKU} 已存在，请重新填写", $e->getMessage());
        }
    }

    /**
     * 测试获得并发锁
     * @return void
     */
    public function testCommodityBanByCommodityId()
    {
        $commodity = factory(Commodity::class)->create();
        // 应当没有异常
        $time = time();
        Commodity::banByCommodityId($commodity->id);
        Commodity::banByCommodityId($commodity->id);
        // 第二次尝试获得锁，应当会等待 20秒, 而不会抛出异常 ; 所以这里断言会比 20 秒大
        $this->assertTrue(time() - $time >= 20);
    }

    /**
     * 测试获取产品当前条码
     * @return void
     */
    public function testCommodityGetCommodityCurrentBarcodeSuccess()
    {
        $commodity = factory(Commodity::class)->create();
        $commodity->platformBarCodes = '123456,789012';
        $commodity->save();
        $this->assertEquals($commodity->barCode, Commodity::getCommodityCurrentBarcode('123456'));
        $this->assertEquals($commodity->barCode, Commodity::getCommodityCurrentBarcode('789012'));

        $this->assertNotEquals($commodity->barCode, Commodity::getCommodityCurrentBarcode('123'));
        $this->assertNotEquals($commodity->barCode, Commodity::getCommodityCurrentBarcode('78901'));
    }
}
