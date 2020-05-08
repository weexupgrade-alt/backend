<?php

namespace App\Http\Controllers\Admin;

use App\BulkPackingMaterial;
use App\Http\Controllers\Traits\PackingMaterialController;

class BulkPackingMaterialsController extends BaseController
{
    use PackingMaterialController;

    protected function getResourceModelName()
    {
        return BulkPackingMaterial::class;
    }

    protected function routeNameSpace()
    {
        return 'admin.bulk-packing-materials';
    }
}
