<?php

namespace App\Services\Business\ThirdpartyLogicServices\Repository\Business;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Api\SfExpress\SfExpressController;
use App\Rules\ValidBase64;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OwenIt\Auditing\AuditableObserver;

class CommodityService
{
    /**
     * @desc 创建至美通系统内商品
     *
     * @param  array  $commodityData
     *
     * @return Commodity|null
     * @throws LogicException
     */
    public function store(array $commodityData): ?Commodity
    {
        // 查找现有商品（按 SKU + user_id）
        $existing = Commodity::where('SKU', $commodityData['SKU'] ?? null)
            ->where('user_id', $commodityData['user_id'] ?? null)
            ->first();

        // 如果是更新且未传 barCode，则沿用原值，避免被置为 null
        if ($existing && !($commodityData['barCode'] ?? null)) {
            $commodityData['barCode'] = $existing->barCode;
        }

        // 基础规则
        $rules = $this->getRules();

        // 更新场景：对唯一性规则忽略当前记录
        if ($existing) {
            $rules['SKU'][4] = Rule::unique('commodities')->ignore($existing->id)->whereNull('deleted_at');
            $rules['barCode'][5] = Rule::unique('commodities')->ignore($existing->id)->whereNull('deleted_at');
        }
        try {
            $data = validator($commodityData, $rules, $this->getMessages())->validate();
        } catch (ValidationException $e) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException($e->validator->errors()->first(), SfExpressController::ERROR_VALIDATION_FAILED['code']);
        }
        if ($existing) {
            // 顺丰主动更新时 不触发 updated 事件 但是需要触发审计
            Event::forget('eloquent.updated: ' . Commodity::class);
            Commodity::observe(AuditableObserver::class);
        }
        // 创建或更新（唯一键：SKU + user_id）
        $commodity = Commodity::updateOrCreate(
            [
                'SKU'     => $data['SKU'],
                'user_id' => $data['user_id'],
            ],
            $data
        );

        // 仅在新建时进行异常货物认领
        if (!$existing) {
            $commodity->fetchReturnPlanEntryError();
        }

        return $commodity;
    }

    /**
     * @desc 获取商品验证规则
     *
     * @return array
     */
    public function getRules(): array
    {
        // 获取所有有效 category_id
        $categoryIds = array_column(config('commodity_categories'), 'id');

        return [
            'user_id'            => ['required'],
            'barCode'            => [
                'nullable',
                'letters',
                'min:5',
                'max:35',
                'regex:/^[a-zA-Z\pN_-_-]+$/u', // 仅允许字母、数字、下划线和短横线
                Rule::unique('commodities')->whereNull('deleted_at'), // 保证唯一性
            ],
            'SKU'                => [
                'required',
                'min:5',
                'max:35',
                'regex:/^[a-zA-Z\p{N}_\-\*\x{FF0B}\x{FF0F}]+$/u',  // 顺丰要求允许字母、数字、下划线、短横线、星号、全角加号（＋）和全角斜杠（／）
                Rule::unique('commodities')->whereNull('deleted_at'),
            ],
            'declareEnglishName' => ['required', 'string', 'max:255', 'not_regex:/[\n\r\t]/'],
            'declareChineseName' => ['required', 'string', 'max:255', 'not_regex:/[\n\r\t]/'],
            'category_id'        => [
                'required',
                Rule::in($categoryIds)
            ],
            'declareValue'       => ['required', 'numeric', 'min:0.01'],
            'weight'             => ['required', 'numeric', 'between:0.01,999999.99'],
            'length'             => ['required', 'numeric', 'between:0.01,999999.99'],
            'height'             => ['required', 'numeric', 'between:0.01,999999.99'],
            'width'              => ['required', 'numeric', 'between:0.01,999999.99'],
            'state'              => ['required', Rule::in(['enabled', 'disabled'])],
            'hasBattery'         => [
                'required',
                Rule::in(GeneralParameterValidationParams::$validateBoolean),
            ],
            'description'        => ['nullable', 'string', 'max:255', 'not_regex:/[\n\r\t]/'],
            'platformSKU'        => ['nullable', 'string', 'max:255', 'not_regex:/[\n\r\t]/'],
            'hsCode'             => ['nullable', 'string', 'max:255', 'not_regex:/[\n\r\t]/'],
            'provenance'         => ['nullable', 'string', 'max:255', 'not_regex:/[\n\r\t]/'],
            'imageBase64'        => [
                'nullable',
                'string',
                new ValidBase64(
                    ['jpg', 'jpeg', 'gif', 'bmp', 'png', 'pdf'],
                    Helper::trans('imageBase64.invalid-base64-image')
                )
            ], // 图片 base64 编码
            'url'                => ['nullable', 'url'],
            'lowerThan'          => ['nullable', 'integer', 'min:0', 'max:2147483647'],
        ];
    }

    public function getMessages(): array
    {
        return [
            'user_id'                      => 'User ID is required',
            'barCode.regex'                => Helper::trans('commodities.update.barcode-regex'),
            'barCode.min'                  => Helper::trans('commodities.update.barcode-min'),
            'barCode.max'                  => Helper::trans('commodities.update.barcode-max'),
            'barCode.unique'               => Helper::trans('commodities.update.barcode-unique'),
            'SKU.regex'                    => Helper::trans('commodities.update.sku-regex'),
            'SKU.min'                      => Helper::trans('commodities.update.sku-min'),
            'SKU.max'                      => Helper::trans('commodities.update.sku-max'),
            'SKU.unique'                   => Helper::trans('commodities.update.sku-unique'),
            'declareEnglishName.required'  => Helper::trans('commodities.update.declareEnglishName-required'),
            'declareEnglishName.max'       => Helper::trans('commodities.update.declareEnglishName-max'),
            'declareEnglishName.not_regex' => Helper::trans('commodities.update.declareEnglishName-not_regex'),
            'declareChineseName.required'  => Helper::trans('commodities.update.declareChineseName-required'),
            'declareChineseName.max'       => Helper::trans('commodities.update.declareChineseName-max'),
            'declareChineseName.not_regex' => Helper::trans('commodities.update.declareChineseName-not_regex'),
            'declareValue.required'        => Helper::trans('commodities.update.declareValue-required'),
            'declareValue.numeric'         => Helper::trans('commodities.update.declareValue-numeric'),
            'declareValue.min'             => Helper::trans('commodities.update.declareValue-min'),
            'weight.required'              => Helper::trans('commodities.update.weight-required'),
            'weight.numeric'               => Helper::trans('commodities.update.weight-numeric'),
            'weight.between'               => Helper::trans('commodities.update.weight-between'),
            'height.required'              => Helper::trans('commodities.update.height-required'),
            'height.numeric'               => Helper::trans('commodities.update.height-numeric'),
            'height.between'               => Helper::trans('commodities.update.height-between'),
            'width.required'               => Helper::trans('commodities.update.width-required'),
            'width.numeric'                => Helper::trans('commodities.update.width-numeric'),
            'width.between'                => Helper::trans('commodities.update.width-between'),
            'length.required'              => Helper::trans('commodities.update.length-required'),
            'length.numeric'               => Helper::trans('commodities.update.length-numeric'),
            'length.between'               => Helper::trans('commodities.update.length-between'),
            'category_id.required'         => Helper::trans('commodities.update.category_id-required'),
        ];
    }
}
