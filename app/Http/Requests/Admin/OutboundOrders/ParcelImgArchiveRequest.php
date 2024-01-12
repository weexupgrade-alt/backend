<?php

namespace App\Http\Requests\Admin\OutboundOrders;

use App\Http\Requests\Request;
use App\OutboundOrder;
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
                        !$outboundOrder = OutboundOrder::query()->find($value)
                    ) {
                        return $fail($this->attributes()[$attribute] . '不存在');
                    }

                    $this->offsetSet('outboundOrder', $outboundOrder);
                }
            ],
            'trackingNo' => [
                'required',
                'string',
                'bail',
                function ($attribute, $value, $fail) {
                    if ($outboundOrder = $this->input('outboundOrder')) {
                        if ($value != $outboundOrder->tracking_no) {
                            return $fail($this->attributes()[$attribute] . '-和订单不匹配');
                        }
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
        return OutboundOrder::$validationAttributes;
    }
}
