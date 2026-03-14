<?php

namespace App\Http\Requests\Admin\WarehouseEntries;

use App\Http\Requests\Request;

class ShelvesStorageLargeVolumeInfoRequest extends Request
{
    public function rules(): array
    {
        return [
            // 清点ID
            'stocktake_id' => [
                'nullable',
            ],
        ];
    }
}
