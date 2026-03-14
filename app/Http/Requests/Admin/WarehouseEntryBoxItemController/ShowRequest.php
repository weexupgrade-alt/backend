<?php

namespace App\Http\Requests\Admin\WarehouseEntryBoxItemController;

use App\Rules\SnowflakeId;
use App\Http\Requests\Request;

class ShowRequest extends Request
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
                'bail',
                new SnowflakeId('id'),
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('warehouse_entry_box_item')
        ]);
    }
}
