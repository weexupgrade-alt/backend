<?php

namespace App\Http\Controllers\Traits;

use App\BulkCommodity;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Services\ExcelReader\MutipleSheetReader;
use App\Services\ExcelWriter\CommodityWriter;
use Auth;
use DB;
use Excel;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

trait CommoditiesController
{
    use ControllerHelpers, PrintAction, ResponseJSON;

    public function __construct()
    {
        parent::__construct();
        view()->share('routeNameSpace', $this->routeNameSpace());
        view()->share('model', $this->getResourceModel());
        view()->share('className', $this->getResourceModelName());
        view()->share('modelName', $this->getResourceModel()->modelName());
    }

    public function index(Request $request)
    {
        $barCode = $request->input('barCode');
        $full = $request->input('full');
        $categoryId = $request->input('categoryId');
        $name = $request->input('name');
        $isEnabled = $request->input('isEnabled');
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);

        $query = $this->getResourceQuery();

        if ($full) {
            $query = $query->withoutDisabled();
        }

        if ($this->getResourceModelName() == BulkCommodity::class) {
            $query = $query->select(DB::raw("*,
        (
            select COALESCE(SUM(storage_count), 0) from bulk_commodity_warehouses
            where bulk_commodity_warehouses.commodity_id = bulk_commodities.id
            and bulk_commodity_warehouses.deleted_at IS NULL
            and bulk_commodity_warehouses.warehouse_id = {$warehouseId}) as storage_count"));
        }

        $commoditiesQuery = $query->where('user_id', Auth::user()->id)->orderBy('id');

        if ($isEnabled == 'true') {
            $commoditiesQuery = $commoditiesQuery->where('state', 'enabled');
        } else if ($isEnabled == 'false') {
            $commoditiesQuery = $commoditiesQuery->where('state', 'disabled');
        }

        if ($barCode) {
            $commoditiesQuery = $commoditiesQuery->bySKU($barCode);
        }

        if ($categoryId) {
            $commoditiesQuery = $commoditiesQuery->where('category_id', $categoryId);
        }

        if ($name) {
            $commoditiesQuery = $commoditiesQuery->where('declareChineseName', 'like', '%' . $name . '%')->orWhere('declareEnglishName', 'like', '%' . $name . '%')->where('user_id', Auth::user()->id)->orderBy('id');
        }

        if ($exportExcel) {
            if ($ids) {
                $commoditiesQuery->whereIn('id', explode(',', $ids));
            }

            return (new CommodityWriter(
                ['resources' => $commoditiesQuery->get(), 'warehouseId' => $warehouseId],
                Auth::user()->id . '产品列表.csv'
            ))->download();
        }

        if ($full) {
            $commodities = $commoditiesQuery->get();
        } else {
            $commodities = $commoditiesQuery->paginate(50);
        }

        return $this->response($commodities);
    }

    public function batchStore(Request $request)
    {
        $name = $this->getResourceModelName() == Commodity::class ? "Commodity" : "BulkCommodity";
        $commodityName = 'App\Services\ExcelReader\\' . $name . 'Reader';
        $commodityReader = new $commodityName();

        try {
            $sheetsReader = new MutipleSheetReader($commodityReader);
            Excel::import($sheetsReader, $request->file('file'));
            $count = $commodityReader->getRowCount();
        } catch (\Maatwebsite\Excel\Validators\ValidationException $e) {
            $failures = $e->failures();
            $err = "";
            foreach ($failures as $failure) {
                foreach ($failure->errors() as $error) {
                    $err .= "Line: " . $failure->row() . " " . $error . "; \n";
                }
            }
            throw new LogicException($err);
        }

        return $this->response([], '成功上传' . $count . '条产品信息');
    }

    public function store(Request $request)
    {
        $modelName = $this->getResourceModelName();
        $rules = $modelName::$rules;

        $this->validate($request, $rules);

        $data = $request->all();
        $image = $request->input('image');
        if ($image) {
            if ($this->getResourceModelName() == BulkCommodity::class && !starts_with($image, 'bulk-commodities/')) {
                return $this->response([], 'Image url must starts with bulk-commodities/', 422);
            }
            if ($this->getResourceModelName() == Commodity::class && !starts_with($image, 'commodities/')) {
                return $this->response([], 'Image url must starts with commodities/', 422);
            }
        }

        $data['user_id'] = Auth::user()->id;
        $commodity = $this->createCommodity($data);

        // 异常货物认领
        if ($this->getResourceModelName() == BulkCommodity::class) {
            $commodity->fetchReturnPlanEntryError();
        }

        return $this->response();
    }

    public function update(Request $request, $id)
    {
        $data = $request->all();
        $image = $request->input('image');

        if ($image) {
            if ($this->getResourceModelName() == BulkCommodity::class && !starts_with($image, 'bulk-commodities/') && !starts_with($image, 'images/')) {
                return $this->response([], 'Image url must starts with bulk-commodities/', 422);
            }
            if ($this->getResourceModelName() == Commodity::class && !starts_with($image, 'commodities/') && !starts_with($image, 'images/')) {
                return $this->response([], 'Image url must starts with commodities/', 422);
            }
        }


        $commodity = $this->findCommodity($id);

        $modelName = $this->getResourceModelName();
        $rules = $modelName::$rules;

        if ($modelName == Commodity::class) {
            $rules['SKU'] = [
                'required',
                'letters',
                'max:20',
                Rule::unique($this->getResourceModel()->getTable())->ignore($commodity->id),
            ];
        }

        if ($modelName == BulkCommodity::class) {
            $rules['barCode'] = Rule::unique($this->getResourceModel()->getTable())->ignore($commodity->id);
        }

        $this->validate($request, $rules);

        //客户端不能更新重量尺寸
        unset($data['weight'], $data['length'], $data['width'], $data['height']);

        $commodity->update($data);

        return $this->response(['redirect' => $this->routeNameSpace() . '.index']);
    }

    public function create()
    {
        if ($this->confirmedClause()) {
            return $this->response([
                'commodity' => $this->getResourceModel()
            ]);
        } else {
            return $this->response();
        }
    }

    public function confirmClause()
    {
        $this->userConfirmClause();
        return $this->response();
    }

    public function edit($id)
    {
        $commodity = $this->findCommodity($id);

        return $this->response($commodity);
    }

    public function show($id, Request $request)
    {
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        $commodity = $this->findCommodity($id);
        if ($this->getResourceModelName() == BulkCommodity::class) {
            $commodity->storage_count = $commodity->storageCountByWarehouseId($warehouseId);
        }

        return $this->response($commodity);
    }

    public function destroy($id, Request $request)
    {
        $commodity = $this->findCommodity($id);
        $commodity->state = 'disabled';
        $commodity->save();

        return $this->response();
    }

    public function enable($id, Request $request)
    {
        $commodity = $this->findCommodity($id);
        $commodity->state = 'enabled';
        $commodity->save();

        return $this->response();
    }

    protected function createCommodity($data)
    {
        return $this->getResourceModel()->create($data);
    }

    protected function chainResourceQuery($query)
    {
        return $query->where('user_id', \Auth::user()->id);
    }

    protected function findCommodity($id)
    {
        return $this->findResourceById($id);
    }

    protected function confirmedClause()
    {
        return \Auth::user()->confirmed_clause;
    }

    protected function userConfirmClause()
    {
        $user = \Auth::user();
        $user->confirmed_clause = true;
        $user->save();
    }
}
