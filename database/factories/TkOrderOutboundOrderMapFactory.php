<?php

namespace Database\Factories;

use App\Models\Tiktok\TkOrderOutboundOrderMap;
use App\User;
use Faker\Generator as Faker;
use Illuminate\Database\Eloquent\Factory;

/** @var Factory $factory */
$factory->define(TkOrderOutboundOrderMap::class, function (Faker $faker) {
    return [
        'user_id' => factory(User::class)->create()->id,
        'tk_original_order_id' => $this->faker->randomNumber(),
        'tk_order_id' => $this->faker->randomNumber(),
        'outbound_order_id' => $this->faker->randomNumber(),
        'package_id' => $this->faker->randomNumber(),
        'order_line_item_ids' => [$this->faker->randomNumber(), $this->faker->randomNumber()],
        'shipping_provider_id' => $this->faker->randomNumber(),
        'shipping_provider_name' => $this->faker->company,
        'tracking_number' => $this->faker->unique()->bothify('??##############'),
        'state' => $this->faker->randomElement([
            TkOrderOutboundOrderMap::MARK_AS_SHIPPED,
            TkOrderOutboundOrderMap::MARK_AS_SHIPPED_FAILED,
            TkOrderOutboundOrderMap::FEEDBACK_SUCCESS,
            TkOrderOutboundOrderMap::FEEDBACK_FAILED
        ]),
        'zipto_order_type' => $this->faker->randomElement(['standard', 'express', 'international']),
        'split_or_combine_tag' => $this->faker->randomElement(['split', 'combine', 'none']),
    ];
});
