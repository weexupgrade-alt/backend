<?php

namespace Database\Factories;

use App\Commodity;
use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Models\Tiktok\ThirdPartyShopCommodityMap;
use App\Models\Tiktok\TkPullOrderLog;
use App\User;
use Faker\Generator as Faker;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(ThirdPartyShopCommodityMap::class, function (Faker $faker) {
    $user = factory(User::class)->create();
    $commodity = factory(Commodity::class)->create(['user_id' => $user->id]);
    return [
        'user_id' => $this->faker->randomNumber(5),
        'third_party_shop_info_id' => factory(ThirdPartyShopInfo::class)->create(['user_id' => $user->id])->id,
        'third_party_product_id' => $this->faker->randomNumber(5),
        'third_party_sku_id' => $this->faker->randomNumber(5),
        'third_party_seller_sku' => $this->faker->unique()->bothify('SKU-#####'),
        'third_party_sku_info' => json_encode(['color' => $this->faker->colorName, 'size' => $this->faker->randomLetter]),
        'local_sku_id' => $commodity->id,
        'local_seller_sku' => $commodity->SKU,
        'platform' => ThirdPartyShopCommodityMap::PLATFORM_TIKTOK,
    ];
});
