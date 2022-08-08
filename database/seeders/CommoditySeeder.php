<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;

class CommoditySeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $commodity = new \App\Commodity([
            'declareChineseName' => 'iPhone',
            'declareEnglishName' => 'iPhone',
            'SKU' => '123124134',
            'declareValue' => 399,
            'weight' => 136,
            'length' => 13.8,
            'width' => 6.7,
            'height' => 0.7,
            'image' => 'http://oni3m1eq6.bkt.clouddn.com/images/3EBKfyiDmOIiNJDT2Qb3FgjXOVCczcVKACzYOU3D.jpeg'
        ]);

        $user = \App\User::first();
        $commodity->user_id = $user->id;

        $commodity->save();
    }
}
