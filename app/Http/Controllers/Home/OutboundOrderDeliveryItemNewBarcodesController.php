<?php

namespace App\Http\Controllers\Home;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\OutboundOrderDeliveryItemNewBarcode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class OutboundOrderDeliveryItemNewBarcodesController extends BaseController
{
    /**
     * @desc 更新NewBarcode的Pdf信息
     * @param Request $request
     * @param $id
     * @return JsonResponse
     * @throws Throwable
     */
    public function updatePdf(Request $request, $id)
    {
        // 验证数据
        $this->validate($request, [
            'new_barcode_image_url' => 'nullable|string',
            'new_barcode' => 'required|letters|min:5|max:35'
        ]);
        // 验证id必须存在
        $newBarCode = OutboundOrderDeliveryItemNewBarcode::find($id);
        throw_if(!$newBarCode, LogicException::class, Helper::trans('outbound-order-delivery-item-new-barcodes.update-pdf.not-found', ['id' => $id]));

        // 更新数据
        $newBarCode->new_barcode_image_url = $request->new_barcode_image_url;
        if ($request->new_barcode) {
            $newBarCode->new_barcode = $request->new_barcode;
        }
        $newBarCode->save();

        return $this->response($newBarCode);
    }
}
