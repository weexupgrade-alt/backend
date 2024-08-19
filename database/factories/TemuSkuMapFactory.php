<?php

use App\Commodity;
use App\Models\TemuSkuMap;
use App\User;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(TemuSkuMap::class, function (Faker $faker) {
    $user = factory(User::class)->create();
    $commodity = factory(Commodity::class)->create(
        ['user_id' => $user->id]
    );
    return [
        'skus' => [$commodity->SKU],
        'cw_custom_code' => $faker->word(),
        'cw_access_token' => $faker->word(),
        'user_id' => $user->id
    ];
});
