<?php

namespace Database\Factories;

use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobEventLog;
use Carbon\Carbon;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(
    HybridPickingOrderJobEventLog::class,
    function (Faker $faker) {
        return [
            'jobable_id' => function () {
                return \factory(HybridPickingOrderJob::class)->create()->id;
            },
            'jobable_type'  => HybridPickingOrderJob::class,
            'event_name'    => $faker->randomElement([
                'ACCEPT',
                'REJECT',
                'HOLDCOMPLETE',
                'HOLDREJECT',
                'HOLDRELEASECOMPLETE',
                'HOLDRELEASEREJECT',
                'CANCELCOMPLETE',
                'CANCELREJECT',
                'UPDATECOMPLETE',
                'UPDATEREJECT',
                'TOTEINDUCT',
                'PICK',
                'PICKCOMPLETE',
                'TOTEMOVE',
                'PUTINDUCT',
                'PUTMOVE',
                'PUT',
                'PUTCOMPLETE',
            ]),
            'event_info'    => $faker->sentence(),
            'event_result'    => $faker->sentence(),
            'is_exception'      => $faker->boolean(),
            'exception_code'    => $faker->word,
            'exception_reason'  => $faker->word,
            'request_id'    => \random_int(100000, 90000000000),
            'originator'    => $faker->randomElement([
                'ZIPTO',
                'LOCUS',
            ]),
            'meta'  => [
                'a',
                'b',
                'c',
                'd',
            ],
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ];
    }
);
