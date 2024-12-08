<?php

namespace App\Http\Controllers\Api\V2\Traits;

use DB;
use Auth;
use App\InboundOrder;
use App\InboundOrderBoxItem;
use App\InboundOrderBox;
use App\Exceptions\LogicException;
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
            throw new LogicException("是否至美通承运必填，请核对");
        }

        if ($isOfficial && !$commercialInvoiceUrl && !$packingListUrl && !$customsFileUrl) {
            throw new LogicException("Commercial Invoice/Packing List/Customs File required.");
        }

        if (!$isOfficial && !$trackingNumber) {
            throw new LogicException("运单号/柜号必填，请核对");
        }

        if (!InboundOrder::supportEntryType($isOfficial, $entryType)) {
            throw new LogicException('不支持的发货类型，请核对');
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
            throw new LogicException(__("exceptions.box-required"));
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

    public function store(Request $request)
    {
        \App\Helper::deprecatedLog('v2.WarehouseEntriesController.store');
        $data = $this->validateRequest($request);
        $res = null;
        DB::transaction(function () use ($data, &$res) {
            $warehouseEntryModelName = $this->getResourceModelName();

            $data['user_id'] = \auth()->id();
            $warehouseEntry = new $warehouseEntryModelName($data);
            $warehouseEntry->save();

            $warehouseEntryBoxModelName = $this->getWarehouseEntryBoxModelName();
            $warehouseEntryBoxItemModelName = $this->getWarehouseEntryBoxItemModelName();

            $itemCount = 0;
            foreach ($data['boxes'] as $index => $value) {
                $box = new $warehouseEntryBoxModelName(['boxId' => $value['box_id']]);
                $box->entry_id = $warehouseEntry->id;
                $box->save();

                foreach ($value['items'] as $item) {
                    $boxItem = new $warehouseEntryBoxItemModelName([
                        'commodity_id' => $item['id'],
                        'count' => $item['count']
                    ]);
                    $itemCount += $item['count'];
                    $box->items()->save($boxItem);
                }

                $warehouseEntry->boxes()->save($box);
            }
            $warehouseEntry->item_count = $itemCount;
            $warehouseEntry->save();
            $res = ["entryId" => $warehouseEntry->entryId];
        });

        return response()->json($res, 200);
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
