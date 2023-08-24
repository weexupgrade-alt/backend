<?php

namespace App\Http\Controllers\Traits;

use App\BulkCommodity;
use App\Helper;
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
use App\Services\ExcelReader\MutipleSheetReader;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\ReturnPlanEntry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

trait ReturnPlanEntriesController
{
    use ControllerHelpers;
    use ResponseJSON;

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

    public function store(Request $request)
    {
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

            $data['user_id'] = \auth()->id();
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
                    $boxData['trackingNumber'] = Helper::removeBlank($boxData['trackingNumber']);
                } else {
                    throw new LogicException("运单号不能为空");
                }

                $validate = Validator::make($boxData, ReturnPlanEntryBox::$rules);
                if ($validate->fails()) {
                    throw new LogicException("运单号:{$boxData['trackingNumber']}重复，请检查");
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

    protected function getCommodities()
    {
        return \Auth::user()->bulkCommodities;  /** @phpstan-ignore-line */
    }

    protected function getCommodityModelName()
    {
        return BulkCommodity::class;
    }

    protected function getWarehouseEntryBoxModelName()
    {
        return ReturnPlanEntryBox::class;
    }

    protected function getWarehouseEntryBoxItemModelName()
    {
        return ReturnPlanEntryBoxItem::class;
    }

    protected function routeNameSpace()
    {
        return 'return-plan.return-plan-entries';
    }

    protected function chainResourceQuery($query)
    {
        return $query->where(['user_id' => \auth()->id()]);
    }

    protected function getResourceModelName()
    {
        return ReturnPlanEntry::class;
    }
}
