<?php

namespace App\Http\Requests\Admin\BulkOutboundOrders;

use App\BulkOutboundOrder;
use App\Helper;
use App\Http\Requests\Request;
use App\OutboundOrder;
use Illuminate\Validation\Rule;

/**
 * @deprecated
 */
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
                        !OutboundOrder::query()->find($value)
                    ) {
                        return $fail($this->attributes()[$attribute] . Helper::trans('bulk-outbound-orders.parcel-img-archive.not-exist'));
                    }

                    $this->offsetSet('bulkOutboundOrderId', $value);
                }
            ],
            'trackingNo' => [
                'required',
                'string',
                'bail',
                function ($attribute, $value, $fail) {
                    if ($bulkOutboundOrder = OutboundOrder::query()->find($this->input('bulkOutboundOrderId'))) {
                        if (
                            !$box = $bulkOutboundOrder->boxes()
                                ->where('tracking_no', $value)
                                ->first()
                        ) {
                            return $fail($this->attributes()[$attribute] . '-' . Helper::trans('bulk-outbound-orders.parcel-img-archive.box-not-exist'));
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
                        return $fail($this->attributes()[$attribute] . '-' . Helper::trans('bulk-outbound-orders.parcel-img-archive.image-path-not-parsed'));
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
                        return $fail($this->attributes()[$attribute] . '-' . Helper::trans('bulk-outbound-orders.parcel-img-archive.image-path-not-parsed'));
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
