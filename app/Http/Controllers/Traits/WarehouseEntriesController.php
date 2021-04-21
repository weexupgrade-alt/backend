<?php

namespace App\Http\Controllers\Traits;

use DB;
use Auth;
use Excel;
use App\Commodity;
use App\ReturnPlanEntryBoxItem;
use App\BulkWarehouseEntry;
use App\WarehouseEntry;
use App\WarehouseEntryBoxItem;
use App\WarehouseEntryBox;
use App\ReturnPlanEntryBox;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use Illuminate\Http\Request;

trait WarehouseEntriesController
{
    use ControllerHelpers, ResponseJSON;

    public function __construct()
    {
        parent::__construct();
        view()->share('model', $this->getResourceModel());
        view()->share('modelName', $this->getResourceModelName());
        view()->share('routeNameSpace', $this->routeNameSpace());
    }

    public function print($id)
    {
        $warehouse_entry = $this->getResourceQuery()
            ->with([
                'boxes' => function ($q) {
                    $q->orderBy('id', 'asc');
                },
                'boxes.items.commodity'
            ])
            ->find($id);
        $is_bulk = $this->getResourceModelName() . "" == "App\\BulkWarehouseEntry";

        return view('home.warehouse-entries.print', compact('warehouse_entry', 'is_bulk'));
    }

    public function index(Request $request)
    {
        $state   = $request->input('state', 'shipping');
        $entryId = $request->input('entryId', null);
        $isTransport = $request->input('isTransport');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $resourcesQuery = $this->getResourceQuery()
            ->where('warehouse_id', $warehouseId)
            ->where('user_id', Auth::user()->id);

        if ($request->route()->getName() == 'home.direct-warehouse-entries.index') {
            $resourcesQuery->where('entryId', 'like', 'I%');
        } elseif ($request->route()->getName() == 'home.warehouse-entries.index') {
            $resourcesQuery->where('entryId', 'like', 'A%');
        } else {
            $resourcesQuery->where('entryId', 'like', 'BA%');
            if ($isTransport) {
                $resourcesQuery->where('is_transport', $isTransport);
            }
        }

        if (isset($entryId)) {
            $resourcesQuery->where('entryId', 'like', '%' . $entryId . '%');
        }

        $countQuery = clone $resourcesQuery;

        if ($state == 'deleted') {
            $resources = $resourcesQuery->orderBy('id', 'desc')->withTrashed()->whereNotNull('deleted_at')->paginate(50);
        } else {
            $resources = $resourcesQuery->orderBy('id', 'desc')->where('state', $state)->paginate(50);
        }

        $onShippingCountQuery = clone $countQuery;
        $shippingCount = $onShippingCountQuery->where('state', WarehouseEntry::STATE_SHIPPING)->count();
        $onShelvesCountQuery = clone $countQuery;
        $onShelvesCount = $onShelvesCountQuery->where('state', WarehouseEntry::STATE_ON_SHELVES)->count();
        $deletedCountQuery = clone $countQuery;
        $deletedCount = $deletedCountQuery->withTrashed()->whereNotNull('deleted_at')->count();

        return $this->response(['data' => $resources, 'meta' => compact('shippingCount', 'onShelvesCount', 'deletedCount')]);
    }

    public function create()
    {
        return $this->response([
            'data' => $this->getCommodities(),
            'meta' => [
                'createUrl' => route($this->routeNameSpace() . '.store'),
                'uploadUrl' => route($this->routeNameSpace() . '.batch-store'),
                'redirectUrl' => route($this->routeNameSpace() . '.index'),
            ],
        ]);
    }

    protected function getCommodities()
    {
        return \Auth::user()->commodities;
    }

    public function batchStore(Request $request)
    {
        $name = $this->getResourceModelName() == WarehouseEntry::class ? "WarehouseEntry" : "BulkWarehouseEntry";
        $entryName = 'App\Services\ExcelReader\\' . $name . 'Reader';
        $warehouseEntryReader = new $entryName();

        try {
            Excel::import($warehouseEntryReader, $request->file('file'));
            $count = $warehouseEntryReader->getRowCount();
        } catch (\Exception $e) {
            throw new LogicException($e->getMessage());
        }

        return $this->response([], '成功上传' . $count . '条产品信息');
    }

    protected function beforeStore($request)
    {
        return $request->input('data');
    }

    public function store(Request $request)
    {
        $isOfficial = $request->input('data.isOfficialShipper');
        $trackingNumber = $request->input('data.number');

        $commercialInvoiceUrl = $request->input('data.commercialInvoiceUrl');
        $packingListUrl = $request->input('data.packingListUrl');
        $customsFileUrl = $request->input('data.customsFileUrl');

        if ($isOfficial && !$commercialInvoiceUrl && !$packingListUrl && !$customsFileUrl) {
            throw new LogicException("Commercial Invoice/Packing List/Customs File required.");
        }

        if (!$isOfficial && !$trackingNumber) {
            throw new LogicException("Tracking Number required.");
        }

        $boxes = $request->input('data.boxes');
        $type = $request->input('data.type');
        $isTransport = $request->input('data.isTransport', false);
        $directOrderIds = $request->input('data.directOrderIds');

        if ($type == 'direct_order') {
            if (count($directOrderIds) < 1) {
                throw new LogicException(__("exceptions.direct-order-required"));
            }
        } else {
            if (count($boxes) < 1) {
                throw new LogicException(__("exceptions.box-required"));
            }
        }

        $data = $this->beforeStore($request);

        DB::transaction(function () use ($data, $boxes, $type, $isTransport, $directOrderIds) {
            $warehouseEntryModelName = $this->getResourceModelName();

            if ($type == 'direct_order') {
                $warehouseEntryModelName = \App\DirectWarehouseEntry::class;
            }

            $data['user_id'] = Auth::user()->id;
            $warehouseEntry = new $warehouseEntryModelName($data);

            if ($warehouseEntryModelName == BulkWarehouseEntry::class) {
                $warehouseEntry->is_transport = !!$isTransport;
            }

            $warehouseEntry->save();

            if ($type == 'direct_order') {
                $warehouseEntry->orders()->saveMany(\App\OutboundOrder::whereIn('id', $directOrderIds)->get());
            }

            $warehouseEntryBoxModelName = $this->getWarehouseEntryBoxModelName();
            $warehouseEntryBoxItemModelName = $this->getWarehouseEntryBoxItemModelName();

            foreach ($boxes as $index => $value) {
                $boxData = ['boxId' => $value['box_id']];
                if (isset($value['trackingNumber'])) {
                    $boxData['trackingNumber'] = $value['trackingNumber'];
                }
                $box = new $warehouseEntryBoxModelName($boxData);
                $box->entry_id = $warehouseEntry->id;
                $box->save();

                foreach ($value['items'] as $item) {
                    $boxItem = new $warehouseEntryBoxItemModelName([
                        'commodity_id' => $item['id'],
                        'count' => $item['count']
                    ]);
                    $box->items()->save($boxItem);
                }

                $warehouseEntry->boxes()->save($box);
            }
        });

        return $this->response();
    }

    public function show($id)
    {
        $warehouseEntry = $this->getResourceQuery()
            ->withTrashed()
            ->with([
                'boxes' => function ($q) {
                    $q->orderBy('id', 'asc');
                },
                'boxes.items'
            ])
            ->where(['id' => $id])
            ->first();

        if ($warehouseEntry) {
            $warehouseEntry->boxes->each(function ($box) {
                $box->items->each->setAppends([
                    'declareEnglishName',
                    'declareChineseName',
                    'SKU',
                    'declareValue',
                    'weight',
                    'barCode',
                ]);
            });
        }

        return $this->response($warehouseEntry);
    }

    public function update($id, Request $request)
    {
        $warehouseEntry = $this->findResourceById($id);
        $data = $request->input('data');
        $warehouseEntry->update($data);

        return $this->response();
    }

    public function destroy($id, Request $request)
    {
        $warehouseEntry = $this->findResourceById($id);

        if ($warehouseEntry) {
            $warehouseEntry->delete();

            $warehouseEntryModelName = $this->getResourceModelName();
            if ($warehouseEntryModelName == 'App\ReturnPlanEntry') {
                $boxes = ReturnPlanEntryBox::where('entry_id', $id)->get();
                foreach ($boxes as $box) {
                    ReturnPlanEntryBoxItem::where('box_id', $box->id)->delete();
                    $box->delete();
                }
            }
        }

        return $this->response();
    }

    public function confirm(Request $request, $id)
    {
        $warehouseEntry = $this->findResourceById($id);

        try {
            if (!$warehouseEntry) {
                throw new LogicException('找不到头程' . $id);
            }

            if ($warehouseEntry->is_official_shipper) {
                $warehouseEntry->runEvent('confirm');
            } else {
                $warehouseEntry->runEvent('confirm_shipping');
            }

            return $this->response();
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 400);
        }
    }

    public function reserve(Request $request, $id)
    {
        $warehouseEntry = $this->findResourceById($id);

        try {
            if (!$warehouseEntry) {
                throw new LogicException('找不到头程' . $id);
            }

            $warehouseEntry->runEvent('reserved');

            return $this->response();
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 400);
        }
    }

    public function approve(Request $request, $id)
    {
        $approved = $request->input('approved', false);
        $questionRemark = $request->input('questionRemark');

        $warehouseEntry = $this->findResourceById($id);

        try {
            if (!$warehouseEntry) {
                throw new LogicException('找不到头程' . $id);
            }

            if (!$warehouseEntry->is_official_shipper) {
                throw new LogicException("非自营承运的头程" . $id);
            }

            if ($approved) {
                $warehouseEntry->runEvent('approved');
            } else {
                $warehouseEntry->questionRemark = $questionRemark;
                $warehouseEntry->save();

                $warehouseEntry->runEvent('approve_failed');
            }

            return $this->response();
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 400);
        }
    }

    public function requestCount(Request $request, $id)
    {
        $warehouseEntry = $this->findResourceById($id);

        if (!$warehouseEntry) {
            return $this->response([], '未找到对应的入库单，请核对', 400);
        } else {
            \DB::transaction(function () use ($warehouseEntry) {
                try {
                    $chargeManager = $warehouseEntry->getChargeManager();
                    $chargeManager->doCharge();
                } catch (UserStatementException $exception) {
                    return $this->response([], $exception->getMessage(), 400);
                }
            });
        }

        return $this->response();
    }

    public function countDetail(Request $request, $id)
    {
        $warehouseEntry = $this->findResourceById($id);
        if (!$warehouseEntry) {
            return $this->response([], '未找到对应的入库单，请核对', 400);
        } else {
            $items = $warehouseEntry->items()->with('commodity')->with('box.entry')->whereHas('box', function ($query) {
                return $query;
            })->whereHas('commodity', function ($query) {
                return $query;
            })->orderBy('id')->get();

            return $this->response($items);
        }
    }

    public function entryDetail($id)
    {
        $res   = WarehouseEntry::find($id);
        $data = [];

        if (isset($res->items)) {
            $items = $res->items;

            foreach ($items as $item) {
                if (isset($data[$item->barCode])) {
                    $data[$item->barCode]['count'] = $data[$item->barCode]['count'] + $item->count;
                    $data[$item->barCode]['real_count'] = $data[$item->barCode]['real_count'] + $item->real_count;
                    $data[$item->barCode]['unqualified_count'] = $data[$item->barCode]['unqualified_count'] + $item->unqualified_count;
                } else {
                    $row['barCode'] = $item->barCode;
                    $row['SKU'] = $item->SKU;
                    $row['declareChineseName'] = $item->declareChineseName;
                    $row['declareEnglishName'] = $item->declareEnglishName;
                    $row['count'] = $item->count;
                    $row['real_count'] = $item->real_count;
                    $row['unqualified_count'] = $item->unqualified_count;
                    $data[$item->barCode] = $row;
                }
            }
        }


        return $this->response($data);
    }

    protected function getResourceModelName()
    {
        return WarehouseEntry::class;
    }

    protected function routeNameSpace()
    {
        return 'home.warehouse-entries';
    }

    protected function getCommodityModelName()
    {
        return Commodity::class;
    }

    protected function getWarehouseEntryBoxModelName()
    {
        return WarehouseEntryBox::class;
    }

    protected function getWarehouseEntryBoxItemModelName()
    {
        return WarehouseEntryBoxItem::class;
    }
}
