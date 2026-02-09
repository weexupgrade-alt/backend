<?php

use App\Warehouse;
use App\WarehouseStorage;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(Warehouse::class, function (Faker $faker) {
    return [
        'id' => $faker->unique()->numberBetween(20000, 99999),
        'phone' => $faker->phoneNumber(),
        'postal_code' => $faker->postcode(),
        'state' => $faker->word(),
        'city' => $faker->city(),
        'street1' => $faker->streetName(),
        'street2' => $faker->streetName(),
        'contact_name' => $faker->name(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'country' => $faker->country(),
        'code' => $faker->word(),
        'type' => $faker->word(),
        'gmt_offset' => $faker->word(),
        'currency' => 'USD',
        'feature_config' => json_encode([
            'inbound_create' => true,
            'outbound_create' => [
                'outbound_order' => true,
                'customer_label' => true,
                'bill_to_third' => true,
                'transfer' => true,
            ],
            'return_create' => true,
            'return_warehouse_create' => true,
        ])
    ];
})->afterCreating(Warehouse::class, function (Warehouse $warehouse, $faker) {
//    for ($i = 1; $i <= 100 ; $i++){
//        factory(WarehousesStorage::class)->create(
//            [
//                'warehouse_id' => $warehouse->id,
//                'container_id' =>  $i
//            ]
//        );
//    }
});
