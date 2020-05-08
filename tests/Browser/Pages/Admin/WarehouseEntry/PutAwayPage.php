<?php

namespace Tests\Browser\Pages\Admin\WarehouseEntry;

use Laravel\Dusk\Browser;
use Laravel\Dusk\Page as BasePage;

class PutAwayPage extends BasePage
{
    /**
     * Get the URL for the page.
     *
     * @return string
     */
    public function url()
    {
        return '/admin/warehouse-entries/put-away';
    }

    /**
     * Assert that the browser is on the page.
     *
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

    public function putAway(Browser $browser, $entryId)
    {
        $browser->type('entryId', $entryId)
            ->press('查询')
            ->assertSee($entryId)
            ->press('上架')
            ->pause(200)
            ->press('确定')
            ->waitForText('确定上架商品')
            ->press('确定')
            ->waitForText('上架成功')
            ->press('确定');
    }
}
