<?php

namespace Tests\Browser;

use Tests\Browser\Pages\Bulk\CommodityCreatePage;
use Tests\Browser\Pages\Bulk\WarehouseEntryCreatePage;
use Tests\DuskTestCase;
use Laravel\Dusk\Browser;
use Illuminate\Foundation\Testing\DatabaseMigrations;

class BulkWarehouseEntryTest extends DuskTestCase
{
    use DatabaseMigrations;

    public function testExample()
    {
        $user = factory(\App\User::class)->create([
            'confirmed_bulk_clause' => true
        ]);

        $admin = factory(\App\AdminUser::class)->create();

        $this->browse(function (Browser $browser) use ($user, $admin) {
            $browser->loginAs($user)
                ->visit(new CommodityCreatePage())
                ->createCommodity();

            $browser->loginAs($user)
                ->visit(new WarehouseEntryCreatePage())
                ->createWarehouseEntry($user);

        });
    }
}
