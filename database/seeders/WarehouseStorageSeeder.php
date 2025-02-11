<?php

namespace Database\Seeders;

use App\Warehouse;
use App\WarehouseStorage;
use Illuminate\Database\Seeder;

class WarehouseStorageSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $warehouse = Warehouse::all();
        foreach ($warehouse as $val) {
            for ($i = 1; $i <= 2000; $i++) {

                // 初始化流通区储位
                WarehouseStorage::withoutEvents(function () use ($val, $i) {
                    WarehouseStorage::create([
                        'container_id' => $i,
                        'warehouse_id' => $val->id,
                        //'data_type' => 'commodity',
                        'allow_type' => 'all',
                        'storage_area' => Warehouse::AREA_RACK,
                    ]);
                });

                // 初始化密集区储位
                WarehouseStorage::withoutEvents(function () use ($val, $i) {
                    WarehouseStorage::create([
                        'container_id' => $i,
                        'warehouse_id' => $val->id,
                        //'data_type' => 'commodity',
                        'allow_type' => 'all',
                        'storage_area' => Warehouse::AREA_STACK,
                    ]);
                });
            }
        }
    }
}
