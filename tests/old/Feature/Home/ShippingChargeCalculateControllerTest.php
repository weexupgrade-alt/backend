<?php

namespace Tests\Feature\Home;

use App\Models\WarehouseShippingChannel;
use App\ShippingChannel;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\old\FeatureTestCase;
use Tests\old\Traits\SignIn;

class ShippingChargeCalculateControllerTest extends FeatureTestCase
{
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        $user = factory(User::class)->make(["balance" => 100, "credit" => 100, "confirmed_clause" =>  true, "email_verify" => 1]);
        $this->mockUserPanel($user->getAttributes());
        $user->save();
        $this->user = $user;
        // 写入仓库绑定渠道数据
        $channels = ShippingChannel::all()->filter(function (ShippingChannel $channel) {
            return $channel->getAttribute("disabled") != "true" && $channel->getAttribute("key") !== "PAC_SS";
        });
        foreach ($channels as $ch) {
            factory(WarehouseShippingChannel::class)->create(["warehouse_id" => 1, "channel_key" => $ch->getAttribute("key")]);
        }
    }

    public function testCalculateShippingOrderSuccess()
    {
        $data = [
            ["country_code" => "US","postal_code" => "17268","state" => "PA","weight" => "3700","length" => "38","width" => "28.5","height" => "18.8","warehouse_id" => 1],
            ["country_code" => "US","postal_code" => "90001","state" => "CA","weight" => "2000","length" => "35","width" => "10","height" => "10","warehouse_id" => 1],
            ["country_code" => "US","postal_code" => "95330","state" => "CA","weight" => "17490","length" => "50","width" => "40","height" => "40","warehouse_id" => 1]
        ];
        foreach ($data as $input) {
            $this->signIn($this->user)->post(
                route("user.shipping-charge-calculator.store"),
                $input
            )->assertStatus(200);
        }
    }
}
