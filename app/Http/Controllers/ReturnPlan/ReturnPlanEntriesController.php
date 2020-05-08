<?php

/**
 * Created by PhpStorm.
 * User: iannil
 * Date: 2017/8/18
 * Time: 下午2:14
 */

namespace App\Http\Controllers\ReturnPlan;

use App\Services\ExcelWriter\ReturnPlanEntryWriter;
use App\Services\ExcelWriter\UserReturnPlanEntryWriter;
use DB;
use Excel;
use App\BulkCommodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Services\ExcelReader\ReturnPlainEntriesExcelReader;
use App\Services\ExcelReader\ReturnPlanEntryReader;

class ReturnPlanEntriesController extends BaseController
{
    use \App\Http\Controllers\Traits\WarehouseEntriesController;

    protected function beforeStore($request)
    {
        $data = $request->json('data');

        if (!$request->input('selected_cant_sold_barcodes') && isset($data['cant_sold_barcodes'])) {
            $data['cant_sold_barcodes'] = null;
        }

        return $data;
    }

    public function batchStore(Request $request)
    {
        try {
            $returnPlanEntryReader = new ReturnPlanEntryReader();
            Excel::import($returnPlanEntryReader, $request->file('file'));
            $count = $returnPlanEntryReader->getRowCount();
        } catch (\Exception $e) {
            throw new LogicException($e->getMessage());
        }

        return response()->json(['data' => '成功上传' . $count . '条产品信息']);
    }

    public function create()
    {
        return view('return-plan.return-plan-entries.create', [
            'commodities' => $this->getCommodities(),
            'createUrl' => route($this->routeNameSpace() . '.store'),
            'redirectUrl' => route($this->routeNameSpace() . '.index'),
        ]);
    }

    public function edit($id)
    {
        $return_plan = $this->getResourceQuery()->with('boxes.items')
            ->where(['user_id' => Auth::user()->id])
            ->where('id', $id)
            ->firstOrFail();

        return view('return-plan.return-plan-entries.edit', [
            'commodities' => $this->getCommodities(),
            'returnPlan' => $return_plan,
            'createUrl' => route($this->routeNameSpace() . '.update', $return_plan),
            'redirectUrl' => route($this->routeNameSpace() . '.index'),
        ]);
    }

    public function index(Request $request)
    {
        $state = $request->input('state', 'draft');
        $entryId = $request->input('entryId', null);
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        $resourcesQuery = $this->getResourceQuery()
            ->where(['user_id' => Auth::user()->id])
            ->where('warehouse_id', $warehouseId);

        if (isset($entryId)) {
            $resourcesQuery->where('entryId', 'like', '%' . $entryId . '%')->OrwhereHas('boxes', function ($query) use ($entryId) {
                return $query->where('trackingNumber', 'like', '%' . $entryId . '%');
            });
        }

        $countQuery = clone $resourcesQuery;

        if ($state == 'deleted') {
            $resources = $resourcesQuery->orderBy('id', 'desc')->withTrashed()->whereNotNull('deleted_at')->paginate(50);
        } else {
            $resources = $resourcesQuery->orderBy('id', 'desc')->where('state', $state)->paginate(50);
        }

        if ($request->input('exportExcel')) {
            return (new UserReturnPlanEntryWriter(
                ['resources' => $resourcesQuery->get()],
                '我的退仓计划.csv'
            ))->download();
        }

        $draftCountQuery = clone $countQuery;
        $draftCount = $draftCountQuery->where('state', 'draft')->count();
        $confirmedCountQuery = clone $countQuery;
        $confirmedCount = $confirmedCountQuery->where('state', 'confirmed')->count();
        $checkingCountQuery = clone $countQuery;
        $checkingCount = $checkingCountQuery->where('state', 'checking')->count();
        $checkedCountQuery = clone $countQuery;
        $checkedCount = $checkedCountQuery->where('state', 'checked')->count();
        $deletedCountQuery = clone $countQuery;
        $deletedCount = $deletedCountQuery->withTrashed()->whereNotNull('deleted_at')->count();

        return view('return-plan.return-plan-entries.index', compact(
            'resources',
            'state',
            'entryId',
            'checkingCount',
            'draftCount',
            'confirmedCount',
            'checkedCount',
            'deletedCount',
            'warehouseId'
        ));
    }

    public function update($id, Request $request)
    {
        $boxes = $request->input('data.boxes');

        $warehouseEntry = $this->findResourceById($id);
        $data = $this->beforeStore($request);

        DB::transaction(function () use ($data, $boxes, $warehouseEntry) {
            $warehouseEntry->update($data);

            foreach ($warehouseEntry->boxes as $box) {
                $box->items()->delete();
                $box->delete();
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

        return response()->json('修改成功');
    }

    public function batchConfirm(Request $request)
    {
        $ids = $request->input('ids');
        $returnPlans = $this->chainResourceQuery($this->getResourceQuery()->whereIn('id', $ids))->get();
        $res = [
            'success' => 0,
            'fail' => 0
        ];

        foreach ($returnPlans as $plan) {
            try {
                $this->confirmEntry($plan);
                $res['success'] += 1;
            } catch (\Exception $exception) {
                $res['fail'] += 1;
            }
        }

        return response()->json($res);
    }

    public function confirm(Request $request, $id)
    {
        $return_plan = $this->findResourceById($id);
        try {
            $this->confirmEntry($return_plan);
        } catch (LogicException $exception) {
            Helper::flashMessage($exception->getMessage(), 'danger');
            return back();
        }

        Helper::flashMessage('操作成功');
        return back();
    }

    protected function confirmEntry($entry)
    {
        \DB::transaction(function () use ($entry) {
            foreach ($entry->boxes as $box) {
                $tracking = $box->trackingNumber;

                if (!$tracking) {
                    throw new LogicException('所有箱子的Tracking都必须填写');
                }

                $existCheck = ReturnPlanEntryBox::query()
                    ->whereHas('entry', function ($query) {
                        $query->where('state', '!=', 'draft');
                    })
                    ->where('trackingNumber', $tracking)
                    ->first();

                if ($existCheck) {
                    throw new LogicException('Tracking: ' . $tracking . ' 已存在');
                }
            }
            $entry->runEvent('confirm');
        });
    }

    public function show($id)
    {
        $entry = $this->findResourceById($id);
        return view('return-plan.return-plan-entries.show', compact('entry'));
    }

    protected function getResourceModelName()
    {
        return ReturnPlanEntry::class;
    }

    protected function getCommodities()
    {
        return \Auth::user()->bulkCommodities;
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
        return $query->where(['user_id' => Auth::user()->id]);
    }
}
