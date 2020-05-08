<?php

namespace Tests\Browser\Pages\Home;

use Laravel\Dusk\Browser;
use Laravel\Dusk\Page as BasePage;

class CommodityCreatePage extends BasePage
{
    /**
     * Get the URL for the page.
     *
     * @return string
     */
    public function url()
    {
        return '/home/commodities/create';
    }

    /**
     * Assert that the browser is on the page.
     *
     * @return void
     */
    public function assert(Browser $browser)
    {
        $browser->assertPathIs($this->url());
        $browser->assertSee('新建产品');
    }

    /**
     * Get the element shortcuts for the page.
     *
     * @return array
     */
    public function elements()
    {
        return [
            '@element' => '#selector',
        ];
    }

    public function createCommodity(Browser $browser)
    {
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

        $browser->type('SKU', $commodityParams['SKU'])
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
            ->waitForText('创建成功', 1);
    }
}
