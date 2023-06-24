<?php

namespace Http\Controllers\Traits;

use App\Commodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class CommoditiesControllerTest extends TestCase
{
    // 方便生成fake数据
    use WithFaker;

    /**
     * @test
     * @group zpc-test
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
}
