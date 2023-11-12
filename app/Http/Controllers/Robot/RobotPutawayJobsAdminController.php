<?php

namespace App\Http\Controllers\Robot;

use App\WarehouseEntry;
use App\Scopes\DataAccessScope;
use App\Models\RobotPutawayJob;
use App\Exceptions\LogicException;
use App\WarehouseEntriesStocktake;
use App\Models\RobotPutawayJobTask;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Http\Requests\Admin\Robot\RobotDoPutAwayRequest;
use App\Services\BackendTask\BTaskRobotPutawayJobCancel;
use App\Services\BackendTask\BTaskRobotPutawayJobConfirm;
use App\Services\Inventory\StorageManager\ShelvesManager;
use App\Http\Requests\Admin\Robot\RobotPutawayJobRequest;
use App\Http\Requests\Admin\Robot\RobotPutawayJobTaskRequest;
use App\Http\Requests\Admin\WarehousesStorage\GetStockTakeRequest;
use App\Http\Requests\Admin\Robot\RobotWarehouseEntrySearchRequest;
use App\Http\Requests\Admin\Robot\RobotWarehouseEntryStocktakeRequest;
use App\Services\Inventory\StockTakeManager\RobotWarehouseEntriesStockTakeManager;

class RobotPutawayJobsAdminController extends Controller
{
    use ChainQuerySearch;

    protected function getJob($id, $type = 'id')
    {
        $job = RobotPutawayJob::where($type, $id)->first();
        if (!$job) {
            throw new LogicException('没有找到对应记录');
        }
        return $job;
    }

    public function index(RobotPutawayJobRequest $request)
    {
        $searchList = [
            'equals' => ['state','warehouse_id','admin_id','robot_id','tote_id','stocktack_id'],
            'between' => ['job_date'],
        ];
        $query = $this->chainQueryWithRequest(RobotPutawayJob::query(), $request, $searchList);
        if ($request->has('robot_sn')) {
            $query->whereHas('robot', function ($sub) use ($request) {
                $sub->where('robot_sn', 'like', '%' . $request->input('robot_sn') . '%');
            });
        }
        if ($request->has('tote_sn')) {
            $query->whereHas('tote', function ($sub) use ($request) {
                $sub->where('tote_sn', 'like', '%' . $request->input('tote_sn') . '%');
            });
        }
        $res = $query->with(['tasks','tote'])->paginate(request('perPage', 20));
        return $this->response($res);
    }

    public function detail(RobotPutawayJobRequest $request)
    {
        $searchList = [
            'equals' => ['id','stocktack_id'],
        ];
        $query = $this->chainQueryWithRequest(RobotPutawayJob::query(), $request, $searchList);
        $job = $query->with(['tasks','tote'])->get();
        return $this->response($job);
    }

    public function task(RobotPutawayJobTaskRequest $request)
    {
        $searchList = [
            'equals' => ['state','task_type','job_id','container_id','storage_area'],
            'like' => ['item_no','item_upc'],
            'between' => ['created_at'],
        ];
        $query = $this->chainQueryWithRequest(RobotPutawayJobTask::query(), $request, $searchList);
        $res = $query->paginate(request('perPage', 20));
        return $this->response($res);
    }

    public function warehouseEntryGetStockTake(GetStockTakeRequest $request)
    {
        $searchList = [
            'equals' => ['source_type|source', 'source_id'],
        ];

        $query = $this->chainQueryWithRequest(WarehouseEntriesStocktake::query(), $request, $searchList);
        $res = $query->where('is_robot_job', true)
            ->orderBy('status', 'desc')
            ->with([
                'items.commodity'
            ])->get();

        return $this->response($res);
    }

    public function warehouseEntrySearch(RobotWarehouseEntrySearchRequest $request)
    {
        $entryId = $request->input('id');
        $entry = WarehouseEntry::where('entryId', $entryId)->with([
            'boxes' => function ($q) {
                $q->orderBy('id', 'asc');
            },
            'boxes.items.commodity' => function ($query) {
                $query->withoutGlobalScope(DataAccessScope::class);
            }
        ])->first();

        if (!$entry) {
            throw new LogicException('没有查找到对应记录');
        }
        if (!$entry->canPutAway()) {
            throw new LogicException("当前头程状态 " . $entry->state . " 无法上架");
        }
        $boxes = [] ;
        $entry->boxes->each(function ($box) use ($entry, &$boxes) {
            $boxArray = $box->toArray();
            $boxArray['items'] = [];
            foreach ($box->items as $item) {
                $item->setAppends([
                    'declareEnglishName',
                    'declareChineseName',
                    'SKU',
                    'declareValue',
                    'weight',
                    'barCode',
                ]);
                // 获取商品储位信息
                $shelveManager = new ShelvesManager(
                    $item->commodity_id,
                    $entry->warehouse_id,
                    $entry->total_items_count,
                    ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
                    $entry->id
                );
                // 根据储位信息判断是否可以使用机器人
                $warehouseStorage = $shelveManager->getAvailableWarehouseStorage();
                $item['canUseRobot'] = false;
                if ($warehouseStorage && $warehouseStorage['can_count'] > 0) {
                    $item['canUseRobot'] = true;
                    $item['warehouseStorage'] = $warehouseStorage;
                    $boxArray['items'][] = $item;
                }
            }
            if (!empty($boxArray['items'])) {
                $boxes[] = $boxArray;
            }
        });
        if (empty($boxes)) {
            throw new LogicException('该头程的所有商品无可用储位，请使用人工上架');
        }
        // 修改返回的头程 boxes 属性，只返回可用机器人的数据
        $res = $entry->toArray();
        $res['boxes'] = $boxes;

        return $this->response($res);
    }

    public function warehouseEntryStocktake(RobotWarehouseEntryStocktakeRequest $request)
    {
        $commodities = $request->input('commodities');
        $sourceId = $request->input('source_id');
        $sourceType = $request->input('source_type');
        $containerStandard = $request->input('container_standard');
        $hasLiveUnloadingCharge = $request->input('has_live_unloading_charge');

        // 机器人部分参数
        $toteId = $request->input('tote_id');
        $manager = new RobotWarehouseEntriesStockTakeManager($commodities, $sourceType, $sourceId, $toteId, $containerStandard, $hasLiveUnloadingCharge);
        // 存储数据
        $manager->stockTake();
        return $this->response();
    }

    public function doPutAwayJob(RobotDoPutAwayRequest $request)
    {
        $stocktakeId = $request->input('stocktake_id');
        $job = $this->getJob($stocktakeId, 'stocktake_id');
        $btask = BTaskRobotPutawayJobConfirm::makeNew([$job->id], auth('admin')->user());
        $btask->dispatch('robot');
        return $this->response();
    }

    public function cancelPutAwayJob(RobotDoPutAwayRequest $request)
    {
        $stocktakeId = $request->input('stocktake_id');
        $job = $this->getJob($stocktakeId, 'stocktake_id');
        $btask = BTaskRobotPutawayJobCancel::makeNew([$job->id], auth('admin')->user());
        $btask->dispatch('robot');
        return $this->response();
    }
}
