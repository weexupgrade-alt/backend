<?php

namespace App\Http\Requests\Admin\OutboundOrders;

use App\Helper;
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
            'trackingNo' => [
                'required',
                'string',
                'bail',
                function ($attribute, $value, $fail) {
                    $outboundOrder = $this->input('outboundOrder');
                    if ($outboundOrder && $value != $outboundOrder->tracking_no) {
                        return $fail(Helper::trans('outbound-orders.parcel-img-archive.tracking-no-not-match', ['attribute' => $this->attributes()[$attribute]]));
                    }
                }
            ],
            'dimensionImageSrc' => [
                'required',
                'url',
                function ($attribute, $value, $fail) {
                    $praseUrl = \parse_url($value);
                    if (empty($praseUrl['path']) || '/' == $praseUrl['path']) {
                        return $fail(Helper::trans('outbound-orders.parcel-img-archive.image-path-not-parsed', ['attribute' => $this->attributes()[$attribute]]));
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
                        return $fail(Helper::trans('outbound-orders.parcel-img-archive.image-path-not-parsed', ['attribute' => $this->attributes()[$attribute]]));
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
