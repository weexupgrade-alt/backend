<?php

namespace Tests\Browser;

use App\BulkOutboundOrder;
use Tests\DuskTestCase;
use Laravel\Dusk\Browser;
use Illuminate\Foundation\Testing\DatabaseMigrations;

class BulkOutboundOrderTest extends DuskTestCase
{
    use DatabaseMigrations;

    public function testCreateOutboundOrder()
    {
        $user = factory(\App\User::class)->create([
            'confirmed_bulk_clause' => true
        ]);

        $commodity = factory(\App\BulkCommodity::class)->create([
            'user_id' => $user->id
        ]);

        $this->browse(function (Browser $browser) use ($user, $commodity) {
            $browser->loginAs($user)
                ->visit('/bulk-service/outbound-orders/create?type=vc')
                ->assertSee('创建VC订单')
                ->waitForText('增加订单货物')
                ->click('.items-container .header button')
                ->waitForText('Source')
                ->click('.el-transfer-panel__item .el-checkbox__input')
                ->click('.el-transfer__buttons .el-icon-arrow-right')
                ->click('.ivu-modal-footer .ivu-btn-primary')
                ->assertSee($commodity->SKU)
                ->type('input[placeholder=仓库编码]', '123')
                ->driver->executeScript('window.scrollTo(0,document.body.scrollHeight)');
            $browser->pause(300)
                ->click('button[data-test-target=submit-button]')
                ->waitForText('提交成功');

            $order = BulkOutboundOrder::first();
            $this->assertEquals($user->id, $order->user_id);
            $this->assertEquals($order->state, 'draft');
            
        });
    }
}
