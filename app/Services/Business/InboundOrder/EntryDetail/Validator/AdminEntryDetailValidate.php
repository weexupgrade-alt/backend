<?php

namespace App\Services\Business\InboundOrder\EntryDetail\Validator;

use App\Helper;
use App\InboundOrder;
use App\Rules\SnowflakeId;

class AdminEntryDetailValidate
{
    public static function rules(): array
    {
        return [
            'id' => [
                'bail',
                'required',
                'integer',
                'min:1',
                new SnowflakeId('id'),
                function ($attribute, $value, $fail) {
                    if (!$inboundOrder = InboundOrder::query()->find($value)) {
                        return $fail(Helper::trans('admin-warehouse-entries.entry-detail.not-found'));
                    }
                },
            ],
        ];
    }

    public static function messages(): array
    {
        return [
            'id.required' => 'ID is required',
            'id.integer' => 'ID must be an integer',
        ];
    }
}
