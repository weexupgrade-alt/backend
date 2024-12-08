<?php

use App\DimensionWithUnit;
use App\PackingMaterial;
use Illuminate\Database\Migrations\Migration;

class ConvertPackingMaterialsFromInToCm extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
//        $materials = PackingMaterial::query()->get();
//
//        foreach ($materials as $material) {
//            $material->update([
//                'length'    => DimensionWithUnit::dimensionInUnit(new DimensionWithUnit($material->length, 'in'), 'cm'),
//                'width'     => DimensionWithUnit::dimensionInUnit(new DimensionWithUnit($material->width, 'in'), 'cm'),
//                'height'    => DimensionWithUnit::dimensionInUnit(new DimensionWithUnit($material->height, 'in'), 'cm'),
//            ]);
//        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
//        $materials = PackingMaterial::query()->get();
//
//        foreach ($materials as $material) {
//            $material->update([
//                'length'    => DimensionWithUnit::dimensionInUnit(new DimensionWithUnit($material->length, 'cm'), 'in'),
//                'width'     => DimensionWithUnit::dimensionInUnit(new DimensionWithUnit($material->width, 'cm'), 'in'),
//                'height'    => DimensionWithUnit::dimensionInUnit(new DimensionWithUnit($material->height, 'cm'), 'in'),
//            ]);
//        }
    }
}
