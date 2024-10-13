<?php

namespace App\Http\Requests\Traits\WarehouseEntriesController;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use App\WarehouseEntry;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        $rule = [
            'exportExcel' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'state' => [
                'nullable',
                Rule::in([
                    WarehouseEntry::SHOW_STATE_DELETED,
                    WarehouseEntry::SHOW_STATE_STOCKING,
                    WarehouseEntry::STATE_DRAFT,
                    WarehouseEntry::STATE_CONFIRMED,
                    WarehouseEntry::STATE_SHIPPING,
                    WarehouseEntry::STATE_RESERVED,
                    WarehouseEntry::STATE_ON_SHELVES,
                    'user_shipping',
                ])
            ],
            'entryId' => [
                'nullable',
                'string',
            ],
            'isTransport' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'filterZeroBoxEntry' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'isOfficialShipper' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'entryType' => [
                'nullable',
                'alpha',
            ],
            'trackingNumber' => [
                'nullable',
                'string',
            ],
            'queryDateRange' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    return GeneralParameterValidationParams::validateDateRange($attribute, $value, $fail);
                },
            ],
        ];
        return array_merge($rule, GeneralParameterValidationParams::$validateWarehouseIdBig['rule']);
    }
}
