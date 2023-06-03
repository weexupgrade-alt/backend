<?php

namespace App\Http\Controllers\Traits;

use App\BulkCommodity;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Services\ExcelReader\MutipleSheetReader;
use App\Services\ExcelWriter\CommodityWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

trait CommoditiesController
{
    use ControllerHelpers;
    use PrintAction;
    use ResponseJSON;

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
        $needStorage = $request->input('needStorage');
        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);

        $query = $this->getResourceQuery();

        if ($full) {
            $query = $query->withoutDisabled();
        }

        if ($this->getResourceModelName() == BulkCommodity::class) {
            $query = $query->select(DB::raw("*,
        (
            select COALESCE(SUM(total_mounted_count), 0) from bulk_commodity_warehouses
            where bulk_commodity_warehouses.commodity_id = bulk_commodities.id
            and bulk_commodity_warehouses.deleted_at IS NULL
            and bulk_commodity_warehouses.warehouse_id = {$warehouseId}) as total_mounted_count"));
        }

        $commoditiesQuery = $query->where('user_id', Auth::user()->id)->orderBy('id');

        if ($isEnabled == 'true') {
            $commoditiesQuery = $commoditiesQuery->where('state', 'enabled');
        } elseif ($isEnabled == 'false') {
            $commoditiesQuery = $commoditiesQuery->where('state', 'disabled');
        }

        if ($barCode) {
            $queryBarCode = explode(',', $barCode);

            if (count($queryBarCode) > 1) {
                $commoditiesQuery->where(function ($_query) use ($queryBarCode) {
                    $_query->whereIn('SKU', $queryBarCode)->orWhereIn('barCode', $queryBarCode);
                });
            } else {
                $qBarCode = array_pop($queryBarCode);
                $commoditiesQuery->where(function ($_query) use ($qBarCode) {
                    $_query->where('SKU', 'like', '%' . $qBarCode . '%')->orWhere('barCode', 'like', '%' . $qBarCode . '%');
                });
            }
        }

        if ($categoryId) {
            $commoditiesQuery = $commoditiesQuery->where('category_id', $categoryId);
        }

        if ($name) {
            $commoditiesQuery = $commoditiesQuery->where(function ($query) use ($name) {
                $query->where('declareChineseName', 'like', '%' . $name . '%')
                      ->orWhere('declareEnglishName', 'like', '%' . $name . '%');
            })
            ->where('user_id', Auth::user()->id)
            ->orderBy('id');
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

        // 是否带库存查询
        if ($needStorage && $this->getResourceModelName() == BulkCommodity::class) {
            $userId = Auth::user()->id;
            $baseSql = "
            select sum(c.mounted_count) as total,c.commodity_id from bulk_warehouse_storages a
	 inner join bulk_storage_boxes b on a.id=b.container_id
	 inner join bulk_storage_box_items c on b.id=c.box_id
     inner join bulk_commodities d on d.id=c.commodity_id
	 where b.deleted_at is null and d.user_id= $userId
	 GROUP BY c.commodity_id";
            $result = DB::select($baseSql);
            $needCounts = array_column($result, 'total', "commodity_id");
            foreach ($commodities as $commodity) {
                $commodity->in_stock_count = key_exists($commodity->id, $needCounts) ? $needCounts[$commodity->id] : 0;
            }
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
            if (
                starts_with($image, 'bulk-commodities/') || starts_with($image, 'commodities/')
            ) {
                //pass
            } else {
                if ($this->getResourceModelName() == BulkCommodity::class) {
                    return $this->response([], 'Image url must starts with bulk-commodities/', 422);
                }
                return $this->response([], 'Image url must starts with commodities/', 422);
            }
        }

        $data['user_id'] = \auth()->id();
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
            if (
                starts_with($image, 'bulk-commodities/') ||
                starts_with($image, 'images/') ||
                starts_with($image, 'commodities/')
            ) {
                //pass
            } else {
                if ($this->getResourceModelName() == BulkCommodity::class) {
                    return $this->response([], 'Image url must starts with bulk-commodities/', 422);
                }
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
        return $this->response([
            'commodity' => $this->getResourceModel()
        ]);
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
            $commodity->total_mounted_count = $commodity->warehouseMountedCountRealTime($warehouseId);
        }

        return $this->response($commodity);
    }

    public function destroy($id, Request $request)
    {
        $commodity = $this->findCommodity($id);
        if ($commodity) {
            $commodity->state = 'disabled';
            $commodity->save();
        }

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
        return $query->where('user_id', \auth()->id());
    }

    protected function findCommodity($id)
    {
        return $this->findResourceById($id);
    }
}
