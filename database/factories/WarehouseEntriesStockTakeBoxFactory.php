<?php

namespace Database\Factories;

use App\BulkWarehouseEntryBox;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;
use Lauthz\Models\Models\WarehouseEntriesStockTakeBox;

class WarehouseEntriesStockTakeBoxFactory extends Factory
{
    protected $model = WarehouseEntriesStockTakeBox::class;

    public function definition(): array
    {
        return [
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
            'stocktake_id' => $this->faker->randomNumber(),
            'user_id' => $this->faker->randomNumber(),
            'box_id' => BulkWarehouseEntryBox::factory(),
        ];
    }
}
