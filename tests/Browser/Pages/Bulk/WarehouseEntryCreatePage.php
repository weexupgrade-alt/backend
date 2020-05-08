<?php

namespace Tests\Browser\Pages\Bulk;

use Laravel\Dusk\Browser;
use Laravel\Dusk\Page as BasePage;

class WarehouseEntryCreatePage extends BasePage
{
    /**
     * Get the URL for the page.
     *
     * @return string
     */
    public function url()
    {
        return '/bulk-service/warehouse-entries/create';
    }

    /**
     * Assert that the browser is on the page.
     *
     * @param  Browser  $browser
     * @return void
     */
    public function assert(Browser $browser)
    {
        $browser->assertPathIs($this->url());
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

    public function createWarehouseEntry(Browser $browser, $user)
    {
        $trackingNumber = '12312312';
        $commodity = $user->bulkCommodities->first();

        $browser->click('.box.ivu-card')
            ->assertSee($commodity->declareChineseName)
            ->click('.ivu-modal .ivu-checkbox-input')
            ->click('.ivu-transfer-operation .ivu-icon-ios-arrow-right')
            ->press('确定')
            ->keys('input[placeholder=请输入运单号]', $trackingNumber)
            ->pause(500)
            ->click('.submit-button')
            ->pause(500)
            ->assertSee('成功添加入库单')
            ->visit('/bulk-service/warehouse-entries')
            ->assertSee($trackingNumber);
    }
}
