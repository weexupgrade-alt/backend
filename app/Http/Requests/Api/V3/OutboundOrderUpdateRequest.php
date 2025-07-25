<?php

namespace App\Http\Requests\Api\V3;

use App\Helper;
use App\OutboundOrder;
use App\Rules\ValidBase64;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OutboundOrderUpdateRequest extends FormRequest
{
    public function rules(): array
    {
        return array_merge(
            [
            'labelImageFileBase64' => [
                'nullable',
                'string',
                new ValidBase64(
                    ['jpg', 'jpeg', 'gif', 'bmp', 'png', 'pdf'],
                    Helper::trans('outbound-order-customer-label.invalid-base64-image')
                )
            ],
            // 箱唛、装箱单、发票、其他 pdf
            'packingSlipFileBase64' => [// 箱唛
                'nullable',
                'string',
                new ValidBase64(
                    ['pdf'],
                    Helper::trans('outbound-order-customer-label.invalid-base64-packing-slip')
                )
            ],
            // packing_list_url 装箱单
            'packingListFileBase64' => [
                'nullable',
                'string',
                new ValidBase64(
                    ['pdf'],
                    Helper::trans('outbound-order-packing-list.file-base64-packing-list')
                )
            ],
            // invoice_url 发票
            'invoiceFileBase64' => [
                'nullable',
                'string',
                new ValidBase64(
                    ['pdf'],
                    Helper::trans('outbound-order.invalid-base64-invoice')
                )
            ],
            // other_url 其他
            'otherFileBase64' => [
                'nullable',
                'string',
                new ValidBase64(
                    ['pdf'],
                    Helper::trans('outbound-order.other-file-invalid-base64-invoice')
                )
            ],
            ],
            GeneralParameterValidationParams::validateErpName(),
            GeneralParameterValidationParams::validateTrackingNo()['rule']
        );
    }

    public function messages(): array
    {
        return array_merge(
            [],
            GeneralParameterValidationParams::validateErpNameMessage(),
            GeneralParameterValidationParams::validateTrackingNo()['message']
        );
    }
}
