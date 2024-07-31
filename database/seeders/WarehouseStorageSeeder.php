<?php

namespace Database\Seeders;

use App\Warehouse;
use App\WarehousesStorage;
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
            for ($i = 1; $i <= 20000; $i++) {
                WarehousesStorage::withoutEvents(function () use ($val, $i) {
                    WarehousesStorage::create(['container_id' => $i, 'warehouse_id' => $val->id, 'data_type' => 'commodity']);
                });
            }
        }
    }
}
