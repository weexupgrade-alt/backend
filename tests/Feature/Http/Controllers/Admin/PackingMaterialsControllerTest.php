<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\PackingMaterial;
use Tests\FeatureTestCase;

class PackingMaterialsControllerTest extends FeatureTestCase
{
    public function testIndexSuccess()
    {
        $queryList = [
            [],
            [
                'g' => '1681267879925',
                'perPage' => '50',
                'page' => '1',
            ],
        ];

        foreach ($queryList as $query) {
            $response = $this->adminSignIn()->getJson(route('admin.packing-materials.index', $query));
            $response->assertStatus(200);
        }
    }

    public function testEditSuccess()
    {
        $packingMaterial = factory(PackingMaterial::class)->create();

        $response = $this->adminSignIn()->getJson(route('admin.packing-materials.edit', $packingMaterial->id));
        $response->assertStatus(200);
    }

    public function testUpdateSuccess()
    {
        $packingMaterial = factory(PackingMaterial::class)->create();
        $payload = [
            'chinese_name' => 'L包装箱241812', // @codingStandardsIgnoreLine
            'english_name' => 'L box 241812',
            'barcode' => 'BOX_LG',
            'charge' => '3.50',
            'length' => '58.00',
            'width' => '43.00',
            'height' => '30.00',
            'weight' => '1200.00',
            'type' => PackingMaterial::TYPE_OTHER,
            'currency' => 'USD',
        ];

        $response = $this->adminSignIn()->patchJson(
            route('admin.packing-materials.update', $packingMaterial->id),
            $payload
        );
        $response->assertStatus(200);
    }
}
