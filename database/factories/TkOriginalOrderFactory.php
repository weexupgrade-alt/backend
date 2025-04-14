<?php

namespace Database\Factories;

use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Models\Tiktok\TkOriginalOrder;
use App\Models\Tiktok\TkPullOrderLog;
use App\User;
use Faker\Generator as Faker;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(TkOriginalOrder::class, function (Faker $faker) {
    $user = factory(User::class)->create();
    return [
        'tk_pull_order_log_id' => factory(TkPullOrderLog::class)->create(['user_id' => $user->id])->id,
        'third_party_shop_info_id' => factory(ThirdPartyShopInfo::class)->create(['user_id' => $user->id])->id,
        'tk_order_id' => $this->faker->randomNumber(9),
        'user_id' => $user->id,
        'tk_warehouse_id' => $this->faker->randomNumber(9),
        'warehouse_code' => 'IL1',
        'fulfillment_type' => Arr::random(['FULFILLMENT_BY_SELLER', 'FULFILLMENT_BY_TIKTOK', 'DILAYANI_TOKOPEDIA']),
        'shipping_type' => Arr::random([TkOriginalOrder::SHIPPING_TYPE_TIKTOK, TkOriginalOrder::SHIPPING_TYPE_SELLER]),
        'split_or_combine_tag' => Arr::random(['COMBINED', 'SPLIT', 'NORMAL']),
        'status' => Arr::random(['UNPAID', 'ON_HOLD', 'AWAITING_SHIPMENT', 'PARTIALLY_SHIPPING', 'AWAITING_COLLECTION', 'IN_TRANSIT', 'DELIVERED', 'COMPLETED', 'CANCELLED']),
        'state' => Arr::random(['UNDISTRIBUTED', 'DISTRIBUTED', 'EXCEPTION', 'BULK_ORDER_CONFIRM_FAIL', 'ORDER_CONFIRM_FAIL']),
        'abnormal_reason' => $this->faker->sentence(),
        'recipient_address' => [
            'full_address' => $this->faker->address(),
            'phone_number' => $this->faker->phoneNumber(),
            'region' => $this->faker->country(),
        ],
        'packages' => [
            [
                'package_id' => $this->faker->randomNumber(9),
                'carrier' => $this->faker->company(),
                'tracking_number' => Str::upper(Str::random(10)),
            ]
        ],
        'line_items' => [
            [
                'product_id' => $this->faker->randomNumber(9),
                'sku_id' => $this->faker->randomNumber(9),
                'quantity' => $this->faker->numberBetween(1, 5),
                'price' => [
                    'currency' => 'USD',
                    'amount' => $this->faker->randomFloat(2, 10, 100),
                ],
            ]
        ],
        'shipping_provider_id' => $this->faker->randomNumber(),
        'shipping_provider' => $this->faker->company(),
        'buyer_user_id' => $this->faker->randomNumber(),
        'tracking_number' => Str::upper(Str::random(10)),
        'buyer_message' => $this->faker->sentence(),
        'buyer_email' => $this->faker->email(),
        'is_cod' => $this->faker->boolean(),
        'is_sample_order' => $this->faker->boolean(20),
        'payment_method_name' => Arr::random(['Credit Card', 'PayPal', 'COD']),
        'payment' => [
            'total_amount' => $this->faker->randomFloat(2, 50, 500),
            'currency' => 'USD',
            'payment_status' => Arr::random(['PAID', 'UNPAID']),
        ],
    ];
});
