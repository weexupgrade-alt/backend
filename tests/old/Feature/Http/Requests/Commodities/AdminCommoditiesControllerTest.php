<?php

namespace Feature\Http\Requests\Commodities;

use App\Commodity;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

class AdminCommoditiesControllerTest extends FeatureTestCase
{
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
     * 校验 discardRecords 请求
     */
    public function testDiscardRecordsRequest()
    {
        // 测试参数 userId 为 1
        $response = $this->adminSignIn()->getJson(route('admin.commodities.discard-records', [
            'userId' => 1,
        ]));
        $response->assertJsonPath('message', '客户ID 的最小长度为 80000 位');

        // 测试参数 warehouseId 为 0
        $response = $this->adminSignIn()->getJson(route('admin.commodities.discard-records', [
            'warehouseId' => 0,
        ]));
        $response->assertJsonPath('message', 'warehouse id 的最小长度为 1 位');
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
        $response = $this->adminSignIn()->putJson(route('admin.commodities.update', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '条码长度不能少于 5 个字符');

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
        $response = $this->adminSignIn()->putJson(route('admin.commodities.update', $data));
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
        $response = $this->adminSignIn()->putJson(route('admin.commodities.update', $data));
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
        $response = $this->adminSignIn()->putJson(route('admin.commodities.update', $data));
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
        $response = $this->adminSignIn()->putJson(route('admin.commodities.update', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'SKU 长度不能少于 5 个字符');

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
        $response = $this->adminSignIn()->putJson(route('admin.commodities.update', $data));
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
        $response = $this->adminSignIn()->putJson(route('admin.commodities.update', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'SKU 已存在');

        // 创建一个5位的 SKU/条码 用于测试
        $commodityMin = factory(Commodity::class)
            ->create(
                [
                    'SKU' => '12342',
                    'barCode' => '12342',
                ]
            );
        $data = [
            'commodity'          => $commodityMin->id,
            'SKU'                => $commodityMin->SKU,
            'barCode'            => $commodityMin->barCode,
            'declareEnglishName' => 'English Name',
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 1,
            'width'              => 1,
            'length'             => $this->faker->numberBetween(1, 999999),
            'height'             => 1,
            'category_id'        => 1,
        ];
        $response = $this->adminSignIn()->putJson(route('admin.commodities.update', $data));
        $response->assertStatus(200);
        // 查询数据库
        $commodityMin = Commodity::query()->find($commodityMin->id);
        $this->assertEquals('12342', $commodityMin->barCode);

        // 测试 declareEnglishName 携带换行符
        $data = [
            'commodity'          => $commodity->id,
            'SKU'                => $commodity->SKU,
            'barCode'            => $commodity->barCode,
            'declareEnglishName' => "English\nName",
            'declareChineseName' => '中文名称',
            'declareValue'       => 1,
            'weight'             => 1,
            'width'              => 1,
            'length'             => $this->faker->numberBetween(1, 999999),
            'height'             => 1,
            'category_id'        =>
            1,
        ];
        $response = $this->adminSignIn()->putJson(route('admin.commodities.update', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '英文申报名称不能包含特殊字符');

        // 测试 declareChineseName 携带换行符
        $data = [
            'commodity'          => $commodity->id,
            'SKU'                => $commodity->SKU,
            'barCode'            => $commodity->barCode,
            'declareEnglishName' => 'English Name',
            'declareChineseName' => "中文\n名称",
            'declareValue'       => 1,
            'weight'             => 1,
            'width'              => 1,
            'length'             => $this->faker->numberBetween(1, 999999),
            'height'             => 1,
            'category_id'        =>
            1,
        ];
        $response = $this->adminSignIn()->putJson(route('admin.commodities.update', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '中文申报名称不能包含特殊字符');
    }
}
