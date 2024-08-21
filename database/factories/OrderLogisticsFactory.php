<?php

use App\BulkOutboundOrder;
use App\Models\OrderLogistics;
use App\OutboundOrder;
use App\User;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(OrderLogistics::class, function (Faker $faker) {

    $code = $faker->randomElement([
        OrderLogistics::CODE_ACCEPTED,
        OrderLogistics::CODE_PICKED_UP,
        OrderLogistics::CODE_OUT_FOR_DELIVERY,
        OrderLogistics::CODE_IN_TRANSIT,
        OrderLogistics::CODE_ON_THE_WAY,
        OrderLogistics::CODE_DELIVERED,
        OrderLogistics::CODE_EXCEPTION,
    ]);

    return [
        'orderable_id'          => factory(OutboundOrder::class)->create([
            'user_id' => User::query()->first()->id,
        ]),
        'orderable_type'        => OutboundOrder::class,
        'channel'               => 'fedex',
        'channel_key'           => 'FedEx_GRD',
        'city'                  => $faker->city,
        'state'                 => $faker->randomElement([
            'IL',
            'CA',
            'NC',
            'GA',
            'DE',
            'GB',
            'MO',
            'NY',
            'AB',
            'TX',
            'ON',
            'WA',
        ]),
        'country'               => $faker->country,
        'country_code'          => $faker->countryCode,
        'postal_code'           => $faker->postcode,
        'time_zone'             => $faker->timezone,
        'event_time'            => now()->format('Y-m-d H:i:s'),
        'event_code'            => $code['code'],
        'event_description'     => $code['en'],
        'event_cn_description'  => $code['cn'],
    ];
});
