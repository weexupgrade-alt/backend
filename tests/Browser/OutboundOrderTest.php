<?php

namespace Tests\Browser;

use App\OutboundOrder;
use Tests\DuskTestCase;
use Laravel\Dusk\Browser;
use Illuminate\Foundation\Testing\DatabaseMigrations;

class OutboundOrderTest extends DuskTestCase
{
    use DatabaseMigrations;

    public function testCreateOutboundOrder()
    {
        $user = factory(\App\User::class)->create([
            'confirmed_clause' => true
        ]);

        $admin = factory(\App\AdminUser::class)->create();
        $commodity = factory(\App\Commodity::class)->create([
            'user_id' => $user->id
        ]);

        $this->browse(function (Browser $browser) use ($user, $admin, $commodity) {
            $address = factory(\App\OrderAddress::class)->make();

            $browser->loginAs($user)
                ->visit('/home/outbound-orders/create')
                ->assertSee('新建出库订单')
                ->press('增加订单货物')
                ->waitForText('Source')
                ->assertSee($commodity->SKU)
                ->click('.ivu-modal .ivu-checkbox-input')
                ->click('.ivu-transfer-operation .ivu-icon-ios-arrow-right')
                ->press('确定')
                ->driver->executeScript('window.scrollTo(0,document.body.scrollHeight)');

            $browser->pause(300)
                ->click('.shipping-channel-select')
                ->pause(100)
                ->click('.ivu-select-item[data-channel-key=USPS_PM]')
                ->pause(100)
                ->keys('input[placeholder=请输入姓名]', $address->contact_name)
                ->keys('input[placeholder=请输入州]', $address->state)
                ->keys('input[placeholder=请输入邮编]', $address->postal_code)
                ->keys('input[placeholder=请输入城市]', $address->city)
                ->keys('textarea[placeholder=请输入地址1]', $address->street1)
                ->press('提交')
                ->pause(500)
                ->assertDialogOpened('保存成功')
                ->acceptDialog()
                ->pause(500)
                ->assertPathIs('/home/outbound-orders');

            $outboundOrder = OutboundOrder::orderBy('id', 'desc')->first();
            $browser->assertSee($outboundOrder->orderId)
                ->clickLink('确认订单')
                ->acceptDialog()
                ->waitForText('操作成功');

            $outboundOrder = OutboundOrder::find($outboundOrder->id);
            $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $outboundOrder->state);
        });
    }
}
