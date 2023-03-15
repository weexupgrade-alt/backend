<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use App\Models\TruckInboundOrder;
use App\User;

class TruckInboundOrderFactory extends Factory
{
    protected $mode = TruckInboundOrder::class;
    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'inbound_sn' => $this->faker->numerify('TI############'),
            'state' => $this->faker->randomElement(['draft','submitted','processing','finished','uncharged']),
            'inbound_type' => $this->faker->randomElement(['express','partly','full']),
            'container_number' => $this->faker->numerify('TST#######'),
            'shipper_order' => $this->faker->numerify(),
            'warehouse_id' => $this->faker->numerify(),
            'user_id' => function () {
                return factory(User::class)->create()->id;
            },
            'plan_shipping_time' => $this->faker->dateTimeThisMonth(),
            'actual_shipping_time' => $this->faker->dateTimeThisMonth(),
            'finish_time' => $this->faker->dateTimeThisMonth(),
            'created_time' => $this->faker->dateTimeThisMonth(),
            'updated_time' => $this->faker->dateTimeThisMonth(),
        ];
    }
}
