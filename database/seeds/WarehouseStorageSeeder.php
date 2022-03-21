<?php

use App\Warehouse;
use Illuminate\Database\Seeder;
use App\WarehousesStorage;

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
        foreach($warehouse AS $val) {
            for($i=1; $i<=20000; $i++) {
                WarehousesStorage::withoutEvents(function () use ($val, $i) {
                    WarehousesStorage::create(['container_id' => $i, 'warehouse_id' => $val->id]);
                });
            }
        }

    }
}
