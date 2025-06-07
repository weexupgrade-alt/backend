<?php

namespace App\Http\Controllers\Traits;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\OrderItem\ShowRequest;
use App\Http\Requests\ReturnPlan\ReturnPlanEntriesController\PriceRequest;
use App\Http\Requests\ReturnPlan\ReturnPlanEntriesController\StoreRequest;
use App\InboundOrder;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use Auth;
use DB;
use Excel;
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

    /**
     * @deprecated
     */
    public function print($id, PriceRequest $request)
    {
        Helper::deprecatedLog(__METHOD__);
        $warehouse_entry = $this->getResourceQuery()
            ->with([
                'boxes' => function ($q) {
                    $q->orderBy('id', 'asc');
                },
                'boxes.items.commodity'
            ])
            ->find($id);

        return view('home.warehouse-entries.print', compact('warehouse_entry'));
    }

    public function store(StoreRequest $request)
    {
        $boxes = $request->input('data.boxes');
        $type = $request->input('data.type');
        $isTransport = $request->input('data.isTransport', false);
        $directOrderIds = $request->input('data.directOrderIds');

        if (count($boxes) < 1) {
            throw new LogicException(Helper::trans("exceptions.box-required"));
        }

        $data = $this->beforeStore($request);

        DB::transaction(function () use ($data, $boxes, $isTransport) {
            $warehouseEntryModelName = $this->getResourceModelName();

            $data['user_id'] = \auth()->id();
            $warehouseEntry = new $warehouseEntryModelName($data);

            if ($warehouseEntryModelName == InboundOrder::class) {
                $warehouseEntry->is_transport = !!$isTransport;
            }
            $warehouseEntry->save();

            $warehouseEntryBoxModelName = $this->getWarehouseEntryBoxModelName();
            $warehouseEntryBoxItemModelName = $this->getWarehouseEntryBoxItemModelName();

            foreach ($boxes as $index => $value) {
                $boxData = ['boxId' => $value['box_id']];
                if (isset($value['trackingNumber'])) {
                    $boxData['trackingNumber'] = $value['trackingNumber'];
                    $boxData['trackingNumber'] = Helper::removeBlank($boxData['trackingNumber']);
                } else {
                    throw new LogicException(Helper::trans("return-plan-entries.store.tracking-number-required"));
                }

                $validate = Validator::make($boxData, ReturnPlanEntryBox::$rules);
                if ($validate->fails()) {
                    throw new LogicException(Helper::trans("return-plan-entries.store.tracking-number-duplicate", ['trackingNumber' => $boxData['trackingNumber']]));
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
        return \Auth::user()->commodities;  /** @phpstan-ignore-line */
    }

    protected function getCommodityModelName()
    {
        return Commodity::class;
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
