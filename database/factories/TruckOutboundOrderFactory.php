<?php

namespace Database\Factories;

use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use App\Models\TruckQueryOrder;
use Illuminate\Database\Eloquent\Factories\Factory;
use App\User;

class TruckOutboundOrderFactory extends Factory
{
    protected $model = TruckOutboundOrder::class;
    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'inbound_id' =>  function () {
                return factory(TruckInboundOrder::class)->create()->id;
            },
            'outbound_sn' => $this->faker->numerify('TO############'),
            'outbound_type' => $this->faker->randomElement(['express','partly','full']),
            'state' => $this->faker->randomElement(['holding','transferred','outbounded']),
            'shipping_channel_key' => $this->faker->randomElement(['FedEx','UPS','Amazon']),
            'tracking_no' => $this->faker->text(),
            'shipping_mark' => $this->faker->numerify(),
            'shipment_id' => $this->faker->numerify(),
            'warehouse_code' => $this->faker->text(),
            'amazon_ref' => $this->faker->numerify(),
            'count' => $this->faker->numberBetween(1, 50),
            'volume' => $this->faker->randomFloat(2, 50),
            'actual_weight' => $this->faker->randomFloat(2, 50),
            'user_id' => function () {
                return factory(User::class)->create()->id;
            },
            'plan_fba_time' => $this->faker->dateTimeThisMonth(),
            'actual_fba_time' => $this->faker->dateTimeThisMonth(),
            'pallet_time' => $this->faker->dateTimeThisMonth(),
            'delivery_time' => $this->faker->dateTimeThisMonth(),
            'pickup_time' => $this->faker->dateTimeThisMonth(),
        ];
    }
}
