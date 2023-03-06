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
            'outbound_dest' => $this->faker->randomElement(['zipto','amazon','private']),
            'state' => $this->faker->randomElement(['holding','transferred','outbounded']),
            'tracking_no' => $this->faker->text(12),
            'shipping_mark' => $this->faker->numerify(),
            'shipment_id' => $this->faker->numerify("FBA########"),
            'warehouse_code' => $this->faker->text(4),
            'amazon_ref' => $this->faker->numerify(8),
            'zipto_ref' => $this->faker->numerify('BA###############'),
            'count' => $this->faker->numberBetween(1, 10000),
            'volume' => $this->faker->randomFloat(1, 10000),
            'actual_weight' => $this->faker->randomFloat(1000, 30000),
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
