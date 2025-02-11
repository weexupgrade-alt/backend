<?php

namespace Feature\Requests\Commodities;

use App\BackendTask;
use App\BulkOutboundOrder;
use App\Commodity;
use App\Jobs\BackendTaskProcessJob;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\OutboundOrderDeliveryItem;
use App\ShippingChannel;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Validation\Rule;
use Mockery;
use Mockery\MockInterface;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class CommoditiesControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $user = User::query()->find(80000);
        $this->user = $user;
    }

    /**
     * 校验 batchStore 方法的参数
     */
    public function testBatchStoreParams()
    {
        $data = [
            'file' => null,
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.batch-store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message

        $response->assertJsonPath('message', 'file 字段必须填写');

        $data = [
            'file' => 'string',
        ];
        $response = $this->postJson(route('home.commodities.batch-store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'file 必须是文件');
    }

    /**
     * 校验 Store Request 的规则
     */
    public function testStoreRequestRules()
    {
        $data = [
            'barCode' => '1234',
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '条码长度不能少于 5 个字符');

        // max
        $data = [
            'barCode' => '12345678901234567890123456789012345678901',
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '条码长度不能超过 35 个字符');

        // regex
        $data = [
            'barCode' => '1234@',
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '条码 必须全部由字母、数字、中划线或下划线字符构成');

        // unique
        $commodity = factory(Commodity::class)->create();
        $data = [
            'barCode' => $commodity->barCode,
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '条码 已存在');

        // SKU min
        $data = [
            'SKU' => '1234',
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'SKU 长度不能少于 5 个字符');

        // SKU max
        $data = [
            'SKU' => '12345678901234567890123456789012345678901',
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'SKU 长度不能超过 35 个字符');

        // SKU regex
        $data = [
            'SKU' => '1234@',
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'SKU 只能包含字母、数字、下划线和短横线');

        // SKU unique
        $commodity = factory(Commodity::class)->create();
        $data = [
            'SKU' => $commodity->SKU,
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'SKU 已存在');

        // declareEnglishName.required
        $data = [
            'barCode'            => '12345',
            'SKU'                => '12345',
            'declareEnglishName' => '',
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '英文申报名称不能为空');

        // declareEnglishName.max
        $data = [
            'barCode'            => '12345',
            'SKU'                => '12345',
            'declareEnglishName' => str_repeat('A', 256),
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '英文申报名称长度不能超过 255 个字符');

        // declareChineseName.required
        $data = [
            'barCode'            => '12345',
            'SKU'                => '12345',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '',
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '中文申报名称不能为空');

        // declareChineseName.max
        $data = [
            'barCode'            => '12345',
            'SKU'                => '12345',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => str_repeat('中', 256),
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '中文申报名称长度不能超过 255 个字符');

        // declareValue.required
        $data = [
            'barCode'            => '12345',
            'SKU'                => '12345',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => '',
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '申报价值不能为空');

        // declareValue.numeric
        $data = [
            'barCode'            => '12345',
            'SKU'                => '12345',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 'string',
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '申报价值必须是数值');

        // declareValue.min
        $data = [
            'barCode'            => '12345',
            'SKU'                => '12345',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 0,
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '申报价值必须大于 0.01');

        // weight.required
        $data = [
            'barCode'            => '12345',
            'SKU'                => '12345',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => '',
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '重量不能为空');

        // weight.numeric
        $data = [
            'barCode'            => '12345',
            'SKU'                => '12345',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 'string',
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '重量必须是数值');

        // weight.between
        $data = [
            'barCode'            => '12345',
            'SKU'                => '12345',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 0,
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '重量必须在 0.01 到 999999.99 之间');

        // length.required
        $data = [
            'barCode'            => '12345',
            'SKU'                => '12345',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 1,
            'length'             => '',
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '长度不能为空');

        // length.numeric
        $data = [
            'barCode'            => '12345',
            'SKU'                => '12345',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 1,
            'length'             => 'string',
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '长度必须是数值');

        // length.between
        $data = [
            'barCode'            => '12345',
            'SKU'                => '12345',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 1,
            'length'             => 0,
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '长度必须在 0.01 到 999999.99 之间');

        // height.required
        $data = [
            'barCode'            => '12345',
            'SKU'                => '12345',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 1,
            'length'             => 1,
            'height'             => '',
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '高度不能为空');

        // height.numeric
        $data = [
            'barCode'            => '12345',
            'SKU'                => '12345',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 1,
            'length'             => 1,
            'height'             => 'string',
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '高度必须是数值');

        // height.between
        $data = [
            'barCode'            => '12345',
            'SKU'                => '12345',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 1,
            'length'             => 1,
            'height'             => 0,
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '高度必须在 0.01 到 999999.99 之间');

        // category_id.required
        $data = [
            'barCode'            => '12345',
            'SKU'                => '12345',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 1,
            'length'             => 1,
            'height'             => 1,
            'width'              => 1,
            'category_id'        => '',
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '分类 ID 不能为空');

        // width.required
        $dataWidth = [
            'barCode'            => '12345',
            'SKU'                => '12345',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 1,
            'length'             => $this->faker->numberBetween(1, 999999),
            'height'             => 1,
            'category_id'        => 1,
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $dataWidth));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '宽度不能为空');

        // 200
        $data = [
            'barCode'            => $this->faker->regexify('/^[a-zA-Z\pN_-_-]{5,35}'),
            'SKU'                => $this->faker->regexify('/^[a-zA-Z\pN_-_-]{5,35}'),
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 1,
            'length'             => 1,
            'height'             => 1,
            'width'              => 1,
            'category_id'        => 1,
        ];
        $response = $this->signIn($this->user)->postJson(route('home.commodities.store', $data));
        $response->assertStatus(200);

        // 查询数据库
        $commodity = Commodity::query()->where('barCode', $data['barCode'])->first();
        $this->assertNotNull($commodity);
        $this->assertEquals($data['barCode'], $commodity->barCode);
        $this->assertEquals($data['SKU'], $commodity->SKU);
        $this->assertEquals('English Name', $commodity->declareEnglishName);
        $this->assertEquals('中文名称', $commodity->declareChineseName);
        $this->assertEquals(1, $commodity->declareValue);
        $this->assertEquals(1, $commodity->weight);
        $this->assertEquals(1, $commodity->length);
        $this->assertEquals(1, $commodity->height);
        $this->assertEquals(1, $commodity->width);
        $this->assertEquals(1, $commodity->category_id);
    }

    /**
     * 校验 Update Request 的规则
     */
    public function testUpdateRequestRules()
    {
        $commodity = factory(Commodity::class)
            ->create(
                [
                    'SKU' => $this->faker->regexify('/^[a-zA-Z\pN_-_-]{5,35}'),
                    'barCode' => $this->faker->regexify('/^[a-zA-Z\pN_-_-]{5,35}'),
                ]
            );
        $data = [
            'commodity'          => $commodity->id,
            'barCode'            => '1234',
            'SKU'                => '12345',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 1,
            'width'              => 1,
            'length'             => $this->faker->numberBetween(1, 999999),
            'height'             => 1,
            'category_id'        => 1,
        ];
        $response = $this->signIn($this->user)->putJson(route('home.commodities.update', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '条码 的最小长度为 5 字符');

        // max
        $data = [
            'commodity'          => $commodity->id,
            'barCode'            => '12345678901234567890123456789012345678901',
            'SKU'                => '12345',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 1,
            'width'              => 1,
            'length'             => $this->faker->numberBetween(1, 999999),
            'height'             => 1,
            'category_id'        => 1,
        ];
        $response = $this->signIn($this->user)->putJson(route('home.commodities.update', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '条码长度不能超过 35 个字符');

        // regex
        $data = [
            'commodity'          => $commodity->id,
            'barCode'            => '1234@',
            'SKU'                => '12345',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 1,
            'width'              => 1,
            'length'             => $this->faker->numberBetween(1, 999999),
            'height'             => 1,
            'category_id'        => 1,
        ];
        $response = $this->signIn($this->user)->putJson(route('home.commodities.update', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '条码 必须全部由字母、数字、中划线或下划线字符构成');

        // unique
        // 创建一个重复的
        factory(Commodity::class)->create(['barCode' => '88888']);

        $data = [
            'commodity'          => $commodity->id,
            'barCode'            => '88888',
            'SKU'                => '12345',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 1,
            'width'              => 1,
            'length'             => $this->faker->numberBetween(1, 999999),
            'height'             => 1,
            'category_id'        => 1,
        ];
        $response = $this->signIn($this->user)->putJson(route('home.commodities.update', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '条码 已存在');

        // SKU min
        $data = [
            'commodity'          => $commodity->id,
            'barCode'            => $commodity->barCode,
            'SKU'                => '1234',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 1,
            'width'              => 1,
            'length'             => $this->faker->numberBetween(1, 999999),
            'height'             => 1,
            'category_id'        => 1,
        ];
        $response = $this->signIn($this->user)->putJson(route('home.commodities.update', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'SKU 的最小长度为 5 字符');

        // SKU max
        $data = [
            'commodity'          => $commodity->id,
            'SKU'                => '12345678901234567890123456789012345678901',
            'barCode'            => $commodity->barCode,
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 1,
            'width'              => 1,
            'length'             => $this->faker->numberBetween(1, 999999),
            'height'             => 1,
            'category_id'        => 1,
        ];
        $response = $this->signIn($this->user)->putJson(route('home.commodities.update', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'SKU 长度不能超过 35 个字符');

        // unique
        // 创建一个重复的
        factory(Commodity::class)->create(['SKU' => '88888']);
        $data = [
            'commodity'          => $commodity->id,
            'SKU'                => '88888',
            'barCode'            => $commodity->barCode,
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 1,
            'width'              => 1,
            'length'             => $this->faker->numberBetween(1, 999999),
            'height'             => 1,
            'category_id'        => 1,
        ];
        $response = $this->signIn($this->user)->putJson(route('home.commodities.update', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'SKU 已存在');

        // 创建一个4位的 SKU/条码 用于测试
        $commodityMin = factory(Commodity::class)
            ->create(
                [
                    'SKU' => '1234',
                    'barCode' => '1234',
                ]
            );
        $data = [
            'commodity'          => $commodityMin->id,
            'SKU'                => $commodityMin->SKU,
            'barCode'            => '22',
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 1,
            'width'              => 1,
            'length'             => $this->faker->numberBetween(1, 999999),
            'height'             => 1,
            'category_id'        => 1,
        ];
        $response = $this->signIn($this->user)->putJson(route('home.commodities.update', $data));
        $response->assertStatus(200);
        // 查询数据库
        $commodityMin = Commodity::query()->find($commodityMin->id);
        $this->assertEquals('22', $commodityMin->barCode);
    }

    /**
     * 校验 Destroy Request 的规则
     */
    public function testDestroyRequestRules()
    {
        $commodity = factory(Commodity::class)->create(['user_id' => 80000]);
        $data = [
            'commodity' => $commodity->id,
        ];
        $response = $this->signIn($this->user)->deleteJson(route('home.commodities.destroy', $data));
        $response->assertStatus(200);

        // 查询数据库
        $commodity = Commodity::query()->find($commodity->id);
        //state = 'disabled';
        $this->assertEquals('disabled', $commodity->state);

        // 测试 id 为字符串
        $data = [
            'commodity' => 'string',
        ];
        $response = $this->signIn($this->user)->deleteJson(route('home.commodities.destroy', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'id 必须是个整数');
    }
}
