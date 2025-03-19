<?php

namespace Database\Factories;

use App\Models\Tiktok\ThirdPartyShopInfo;
use App\User;
use Faker\Generator as Faker;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(ThirdPartyShopInfo::class, function (Faker $faker) {
    return [
        'user_id' => factory(User::class)->create()->id,
        'shop_id' => $this->faker->unique()->numberBetween(100000, 999999),
        'shop_name' => $this->faker->company,
        'platform' => 'TIKTOK',
        'shop_access_token' => hash('sha256', $this->faker->uuid),
        'shop_refresh_token' => hash('sha256', $this->faker->uuid),
        'access_token_expire_in' => now()->addDays(15)->timestamp,
        'refresh_token_expire_in' => now()->addDays(10)->timestamp,
        'tk_shop_cipher' => $this->faker->lexify('cipher_????'),
        'tk_shop_code' => $this->faker->bothify('CODE_##??'),
        'tk_seller_base_region' => $this->faker->countryCode,
        'tk_open_id' => $this->faker->uuid,
        'tk_seller_name' => $this->faker->name,
        'tk_user_type' => $this->faker->randomElement(['SELLER', 'PARTNER']),
        'tk_granted_scopes' => [],
        'tk_warehouse_map' => [],
    ];
});
