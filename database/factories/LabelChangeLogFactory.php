<?php

use App\Models\LabelChangeLog;
use App\OutboundOrder;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(LabelChangeLog::class, function (Faker $faker) {
    return [
        'orderable_type' => OutboundOrder::class,
        'orderable_id' => function () {
            return factory(OutboundOrder::class)->create()->id;
        },
        'label_md5' => $faker->word(),
        'label_image_url' => $faker->word(),
        'change_type' => $faker->randomElement(['getlabel', 'watermark']),
    ];
});
