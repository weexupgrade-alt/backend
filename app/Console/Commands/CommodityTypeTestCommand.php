<?php

namespace App\Console\Commands;

use App\BulkCommodity;
use App\Commodity;
use App\Helper;
use Faker\Generator ;
use Faker\Factory;
use Illuminate\Console\Command;

/**
 * Class CommodityTypeTestCommand
 * @package App\Console\Commands
 * 随机货物类型测试脚本
 */
class CommodityTypeTestCommand extends Command
{
    protected $signature = 'commodity-type:run';

    protected $description = '测试货物类型';

    private function random(){
        $faker = Factory::create();
        $weight = $faker->randomElement([
            $faker->numberBetween(1,450),
            $faker->numberBetween(451,6750),
            $faker->numberBetween(6751,31500),
            $faker->numberBetween(31501,40000),
            $faker->numberBetween(40001,100000),
        ]);

        $length = $faker->randomElement([
            $faker->numberBetween(1,25),
            $faker->numberBetween(26,50),
            $faker->numberBetween(51,120),
            $faker->numberBetween(121,240),
            $faker->numberBetween(241,300),
        ]);

        $width = $faker->randomElement([
            $faker->numberBetween(1,20),
            $faker->numberBetween(21,40),
            $faker->numberBetween(41,100),
            $faker->numberBetween(101,160),
            $faker->numberBetween(160,240),
        ]);
        $height = $faker->randomElement([
            $faker->numberBetween(1,2.5),
            $faker->numberBetween(2.6,25),
            $faker->numberBetween(26,80),
            $faker->numberBetween(81,100),
            $faker->numberBetween(101,200),
        ]);
        return [$weight, $length, $width, $height];
    }

    public function handle()
    {
        Helper::writeLog('commodity-type-test', '----随机测试100个小包产品-----');
        for ($i = 0 ; $i < 100 ; $i ++ ){
            [$weight, $length, $width, $height] = $this->random();
            $commodity = factory(Commodity::class)->make([
                'user_id' => 81001,
                'weight' => $weight,
                'length' => $length,
                'width' => $width,
                'height' => $height,
            ]);
            $type = $commodity->getCommodityType();
            $log = "weight: {$commodity->weight}, length: {$commodity->length}, width: {$commodity->width}, height: {$commodity->height}, type: {$type}";
            Helper::writeLog('commodity-type-test', $log);
        }

        Helper::writeLog('commodity-type-test', '----随机测试100个大包产品-----');
        for ($i = 0 ; $i < 100 ; $i ++ ){
            [$weight, $length, $width, $height] = $this->random();
            $commodity = factory(BulkCommodity::class)->make([
                'user_id' => 81001,
                'weight' => $weight,
                'length' => $length,
                'width' => $width,
                'height' => $height,
            ]);
            $type = $commodity->getCommodityType();
            $log = "weight: {$commodity->weight}, length: {$commodity->length}, width: {$commodity->width}, height: {$commodity->height}, type: {$type}";
            Helper::writeLog('commodity-type-test', $log);
        }

    }
}
