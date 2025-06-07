<?php

namespace App\Http\Controllers\Api\V2\Traits;

use App\Exceptions\LogicException;
use App\InboundOrder;
use App\InboundOrderBox;
use App\Helper;
use App\InboundOrderBoxItem;
use DB;
use Illuminate\Http\Request;

trait WarehouseEntriesController
{
    use ControllerHelpers;
    use ResponseJSON;

    protected function validateRequest($request)
    {
        $isOfficial = $request->input('isOfficialShipper', null);
        $entryType = $request->input('entryType');
        $trackingNumber = $request->input('trackingNumber');

        $commercialInvoiceUrl = $request->input('commercialInvoiceUrl');
        $packingListUrl = $request->input('packingListUrl');
        $customsFileUrl = $request->input('customsFileUrl');
        $isTransport = $request->input('isTransport', false);
        $remark = $request->input('remark', '');

        if (is_null($isOfficial)) {
            throw new LogicException(Helper::trans("warehouse-entries.validate-request.is-official-required"));
        }

        if ($isOfficial && !$commercialInvoiceUrl && !$packingListUrl && !$customsFileUrl) {
            throw new LogicException(Helper::trans("warehouse-entries.validate-request.documents-required"));
        }

        if (!$isOfficial && !$trackingNumber) {
            throw new LogicException(Helper::trans("warehouse-entries.validate-request.tracking-number-required"));
        }

        if (!InboundOrder::supportEntryType($isOfficial, $entryType)) {
            throw new LogicException(Helper::trans('warehouse-entries.validate-request.unsupported-entry-type'));
        }

        $boxes = $request->input('boxes');
        $boxes = collect($boxes)->filter(function ($value, $key) {
            if (!isset($value['items']) || count($value['items']) < 1) {
                return false;
            }

            $first = $value['items'][0];
            if (!isset($first['id']) || !isset($first['count'])) {
                return false;
            }

            return true;
        })->all();

        if (count($boxes) < 1) {
            throw new LogicException(Helper::trans("exceptions.box-required"));
        }

        $data = [
            'is_official_shipper' => $isOfficial,
            'entry_type' => $entryType,
            'trackingNumber' => $trackingNumber,
            'commercial_invoice_url' => $commercialInvoiceUrl,
            'packing_list_url' => $packingListUrl,
            'customs_file_url' => $customsFileUrl,
            'boxes' => $boxes,
            'remark' => $remark
        ];

        $warehouseEntryModelName = $this->getResourceModelName();
        if ($warehouseEntryModelName == InboundOrder::class) {
            $data['is_transport'] = !!$isTransport;
        }

        $request->merge([
            'data' => $data,
        ]);

        return $request->input('data');
    }

    protected function getResourceModelName()
    {
        return InboundOrder::class;
    }

    protected function getWarehouseEntryBoxModelName()
    {
        return InboundOrderBox::class;
    }

    protected function getWarehouseEntryBoxItemModelName()
    {
        return InboundOrderBoxItem::class;
    }
}
