<?php

namespace Tests\Browser\Pages\Admin\WarehouseEntry;

use Laravel\Dusk\Browser;
use Laravel\Dusk\Page as BasePage;

class WarehouseEntriesPage extends BasePage
{
    /**
     * Get the URL for the page.
     *
     * @return string
     */
    public function url()
    {
        return '/admin/warehouse-entries';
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
}
