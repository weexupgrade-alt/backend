<?php

namespace Tests\Browser;

use Tests\DuskTestCase;
use Laravel\Dusk\Browser;
use Illuminate\Foundation\Testing\DatabaseMigrations;

class CreateCommodityTest extends DuskTestCase
{
    use DatabaseMigrations;

    public function testCreateCommodity()
    {
        $user = factory(\App\User::class)->create();
        $commodityParams = [
            'SKU' => '4551564654',
            'category_id' => 205,
            'declareChineseName' => '苹果手机',
            'declareEnglishName' => 'iPhone',
            'description' => '描述哈哈哈',
            'declareValue' => 100,
            'weight' => 200,
            'length' => 10,
            'width' => 10,
            'height' => 10,
        ];

        $this->browse(function($browser) use ($user, $commodityParams) {
            $browser->loginAs($user)
                ->visit(route('home.commodities.create'))
                ->assertSee('使用条款')
                ->assertSee('同意条款')
                ->clickLink('同意条款')
                ->assertSee('新建产品')
                ->visit(route('home.commodities.create'))
                ->assertSee('新建产品')
                ->type('SKU', $commodityParams['SKU'])
                ->value('select[name=category_id]', $commodityParams['category_id'])
                ->type('declareChineseName', $commodityParams['declareChineseName'])
                ->type('declareEnglishName', $commodityParams['declareEnglishName'])
                ->type('description', $commodityParams['description'])
                ->type('declareValue', $commodityParams['declareValue'])
                ->type('weight', $commodityParams['weight'])
                ->type('length', $commodityParams['length'])
                ->type('width', $commodityParams['width'])
                ->type('height', $commodityParams['height'])
                ->press('保存')
                ->waitForText('创建成功', 1)
                ->visit(route('home.commodities.index'))
                ->assertSee($commodityParams['declareChineseName']);
        });
    }
}
