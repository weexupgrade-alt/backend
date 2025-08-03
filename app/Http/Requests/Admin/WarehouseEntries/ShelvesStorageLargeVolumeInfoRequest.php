<?php

namespace App\Http\Requests\Admin\WarehouseEntries;

use App\Helper;
use App\Services\Business\Inventory\StorageManager\ShelvesManager;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShelvesStorageLargeVolumeInfoRequest extends FormRequest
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
