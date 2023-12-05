<?php

namespace App\Console\Commands\Ones\Currency;

use App\PackingMaterial;
use App\Warehouse;

class InitCadPackingMaterials extends \Illuminate\Console\Command
{
    protected $signature = 'ones:init-cad-packing-materials';

    protected $description = '一次性脚本，加币上线之后初始化加币包材';

    public function handle(): void
    {
        // 初始化包材
        $packingMaterialsList = [
            [
                'name' => 'M塑封袋',
                'charge' => '0.5',
                'length' => '35.60',
                'width' => '22.90',
                'height' => '2.00',
                'weight' => '38.00',
                'barcode' => 'PAK_MD_CAD',
            ], [
                'name' => 'M泡沫袋',
                'charge' => '0.8',
                'length' => '35.00',
                'width' => '23.00',
                'height' => '2.00',
                'weight' => '38.00',
                'barcode' => 'PAK_PAD_CAD',
            ], [
                'name' => 'S包装箱',
                'charge' => '2.5',
                'length' => '30.00',
                'width' => '22.00',
                'height' => '22.00',
                'weight' => '250.00',
                'barcode' => 'BOX_SM_CAD',
            ], [
                'name' => 'M包装箱',
                'charge' => '3.5',
                'length' => '48.00',
                'width' => '40.00',
                'height' => '33.00',
                'weight' => '800.00',
                'barcode' => 'BOX_MD_CAD',
            ], [
                'name' => 'L包装箱',
                'charge' => '4.5',
                'length' => '58.00',
                'width' => '43.00',
                'height' => '30.00',
                'weight' => '1200.00',
                'barcode' => 'BOX_LG_CAD',
            ], [
                'name' => '自定义',
                'charge' => '0',
                'length' => '62.00',
                'width' => '48.00',
                'height' => '23.00',
                'weight' => '2000.00',
                'barcode' => 'UNDFN_CAD',
            ], [
                'name' => 'XS包装箱',
                'charge' => '0',
                'length' => '0',
                'width' => '0',
                'height' => '0',
                'weight' => '0',
                'barcode' => 'BOX_XS_CAD',
            ],
        ];

        foreach ($packingMaterialsList as $item) {
            $packingMaterials = new PackingMaterial();
            $packingMaterials->name = $item['name'];
            $packingMaterials->charge = floatval($item['charge']);
            $packingMaterials->length = floatval($item['length']);
            $packingMaterials->width = floatval($item['width']);
            $packingMaterials->height = floatval($item['height']);
            $packingMaterials->weight = floatval($item['weight']);
            $packingMaterials->barcode = $item['barcode'];
            $packingMaterials->currency = Warehouse::CURRENCY_CAD;
            $packingMaterials->save();
            $massage = $item['name'] . '，包材创建完毕';
            print_r($massage . PHP_EOL);
        }
    }
}
