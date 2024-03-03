<?php

namespace App\Http\Requests\Admin\BulkOutboundOrders;

use App\BulkOutboundOrder;
use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class ParcelImgArchiveRequest extends Request
{
    /**
     * Defining the URL parameters (e.g, `/user/{id}`) allows applying
     * validation rules on them and allows accessing them like request data.
     *
     * @var  array
     */
    protected $urlParameters = [
        'id',
    ];

    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'bail',
                function ($attribute, $value, $fail) {
                    if (
                        !BulkOutboundOrder::query()->find($value)
                    ) {
                        return $fail($this->attributes()[$attribute] . '不存在');
                    }

                    $this->offsetSet('bulkOutboundOrderId', $value);
                }
            ],
            'trackingNo' => [
                'required',
                'string',
                'bail',
                function ($attribute, $value, $fail) {
                    if ($bulkOutboundOrder = BulkOutboundOrder::query()->find($this->input('bulkOutboundOrderId'))) {
                        if (
                            !$box = $bulkOutboundOrder->boxes()
                                ->where('tracking_no', $value)
                                ->first()
                        ) {
                            return $fail($this->attributes()[$attribute] . '-对应的 box 不存在');
                        }
                        $this->offsetSet('box', $box);
                    }
                }
            ],
            'dimensionImageSrc' => [
                'required',
                'url',
                function ($attribute, $value, $fail) {
                    $praseUrl = \parse_url($value);
                    if (empty($praseUrl['path']) || '/' == $praseUrl['path']) {
                        return $fail($this->attributes()[$attribute] . '-未解析到图片路径');
                    }
                    $this->offsetSet('dimensionImageSrc', $praseUrl['path']);
                }
            ],
            'parcelImageSrc' => [
                'required',
                'url',
                function ($attribute, $value, $fail) {
                    $praseUrl = \parse_url($value);
                    if (empty($praseUrl['path']) || '/' == $praseUrl['path']) {
                        return $fail($this->attributes()[$attribute] . '-未解析到图片路径');
                    }
                    $this->offsetSet('parcelImageSrc', $praseUrl['path']);
                }
            ],
            'length' => [
                'required',
                'numeric',
            ],
            'width' => [
                'required',
                'numeric',
            ],
            'height' => [
                'required',
                'numeric',
            ],
            'unit' => [
                'required',
                'string',
                Rule::in([
                    'cm',
                    'inch',
                ])
            ],
        ];
    }

    public function attributes(): array
    {
        return BulkOutboundOrder::$validationAttributes;
    }
}
