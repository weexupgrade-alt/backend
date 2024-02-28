<?php

namespace Http\Controllers\Traits;

use App\Commodity;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use Tests\Traits\SignIn;

class CommoditiesControllerTest extends TestCase
{
    // 方便生成fake数据
    use WithFaker;
    use DatabaseTransactions;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
    }

    /**
     * @test
     * @return void
     */
    public function testCommodityLabelWrap()
    {
        $this->seed(TestingSeeder::class);
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // 断言视图里面的div 是否够数量
        $ids = [
            $this->faker->randomNumber(2)
        ];
        $nums = 1;
        $style = 'Product85';

        $colNum = 5;
        $rowNum = 8;
        $itemWidth = '40mm';
        $itemHeight = '30mm';
        $pageWidth = '210mm';


        $routeNameSpace = 'home.commodities';
        $resources = [$commodity];

        $content = (string) $this->view('home.commodities.print', compact('resources', 'itemWidth', 'itemHeight', 'nums', 'ids', 'style', 'pageWidth', 'colNum', 'rowNum', 'routeNameSpace'));

        $html = '<div style="page-break-after: always;"></div>';
        $count = substr_count($content, $html);
        $this->assertEquals(0, $count);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @return void
     */
    public function testEdit()
    {
        $user = User::query()->find(80000);
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $response = $this->signIn($user)->get(route('home.commodities.edit', ['commodity' => $commodity->id]));
        $response->assertOk();

        $response = $this->signIn($user)->get(route('home.commodities.edit', ['commodity' => 'asdasd']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是数字', $content['message']);

        $response = $this->signIn($user)->get(route('home.commodities.edit', ['commodity' => '-2']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @return void
     */
    public function testShow()
    {
        $user = User::query()->find(80000);
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $response = $this->signIn($user)->get(route('home.commodities.show', ['commodity' => $commodity->id]));
        $response->assertOk();

        $response = $this->signIn($user)->get(route('home.commodities.show', ['commodity' => 'asdasd']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是数字', $content['message']);

        $response = $this->signIn($user)->get(route('home.commodities.show', ['commodity' => '-2']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @return void
     */
    public function testIndex()
    {
        $user = User::query()->find(80000);
        $commodity = factory(Commodity::class)->create([
            'declareChineseName' => 'zxc qwe 123',
            'user_id' => 80000,
        ]);
        $response = $this->signIn($user)->get(route('home.commodities.index'));
        $response->assertOk();

        $response = $this->signIn($user)->get(
            route(
                'home.commodities.index',
                [
                    'warehouseId' => 'zxczxc',
                ]
            ),
        );
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('warehouse id 必须是个整数', $content['message']);


        $response = $this->signIn($user)->get(
            route(
                'home.commodities.index',
                [
                    'ids' => [
                        'asdasd',
                    ],
                ]
            )
        );
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('ids.0 必须是数字', $content['message']);

        $response = $this->signIn($user)->get(
            route(
                'home.commodities.index',
                [
                    'ids' => [
                        '-12',
                    ],
                ]
            )
        );
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('ids.0 的最小长度为 1 位', $content['message']);

        $response = $this->signIn($user)->get(
            route(
                'home.commodities.index',
                [
                    'ids' => [
                        $commodity->id,
                    ],
                    'barCode' => $commodity->barCode,
                    'full' => 'full',
                ]
            )
        );
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 full 是无效的', $content['message']);

        $response = $this->signIn($user)->get(
            route(
                'home.commodities.index',
                [
                    'ids' => [
                        $commodity->id,
                    ],
                    'barCode' => $commodity->barCode,
                    'full' => true,
                    'categoryId' => 'item',
                ]
            )
        );
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('category id 必须是个整数', $content['message']);

        $response = $this->signIn($user)->get(
            route(
                'home.commodities.index',
                [
                    'ids' => [
                        $commodity->id,
                    ],
                    'barCode' => $commodity->barCode,
                    'full' => true,
                    'categoryId' => $commodity->category_id,
                    'name' => $commodity->declareChineseName,
                    'isEnabled' => 'zxc',
                ]
            )
        );
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 is enabled 是无效的', $content['message']);

        $response = $this->signIn($user)->get(
            route(
                'home.commodities.index',
                [
                    'ids' => [
                        $commodity->id,
                    ],
                    'barCode' => $commodity->barCode,
                    'full' => true,
                    'categoryId' => $commodity->category_id,
                    'name' => $commodity->declareChineseName,
                    'isEnabled' => true,
                    'needStorage' => 'zxczxc',
                ]
            )
        );
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 need storage 是无效的', $content['message']);

        $response = $this->signIn($user)->get(
            route(
                'home.commodities.index',
                [
                    'ids' => [
                        $commodity->id,
                    ],
                    'barCode' => $commodity->barCode,
                    'full' => true,
                    'categoryId' => $commodity->category_id,
                    'name' => $commodity->declareChineseName,
                    'isEnabled' => true,
                    'needStorage' => true,
                    'exportExcel' => 'zxczxc',
                ]
            )
        );
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 export excel 是无效的', $content['message']);
    }
}
