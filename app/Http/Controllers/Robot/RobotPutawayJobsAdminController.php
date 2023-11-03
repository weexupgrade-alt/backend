<?php

namespace App\Http\Controllers\Robot;

use App\WarehouseEntry;
use App\Scopes\DataAccessScope;
use App\Models\RobotPutawayJobs;
use App\Exceptions\LogicException;
use App\Models\RobotPutawayJobTasks;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Http\Requests\Admin\Robot\RobotPutawayJobsRequest;
use App\Http\Requests\Admin\Robot\RobotPutawayJobTasksRequest;
use App\Http\Requests\Admin\Robot\RobotWarehouseEntrySearchRequest;
use App\Http\Requests\Admin\Robot\RobotWarehouseEntryStocktakeRequest;
use App\Services\Inventory\StockTakeManager\RobotWarehouseEntriesStockTakeManager;
use App\Services\Inventory\StorageManager\ShelvesManager;

class RobotPutawayJobsAdminController extends Controller
{
    use ChainQuerySearch;

    public function index(RobotPutawayJobsRequest $request)
    {
        $searchList = [
            'equals' => ['state','warehouse_id','admin_id','robot_id','tote_id'],
            'between' => ['job_date'],
        ];
        $query = $this->chainQueryWithRequest(RobotPutawayJobs::query(), $request, $searchList);

        $res = $query->with('tasks')->paginate(request('perPage', 20));
        return $this->response($res);
    }
    public function task(RobotPutawayJobTasksRequest $request)
    {
        $searchList = [
            'equals' => ['state','task_type','job_id','container_id','storage_area'],
            'like' => ['item_no','item_upc'],
            'between' => ['created_at'],
        ];
        $query = $this->chainQueryWithRequest(RobotPutawayJobTasks::query(), $request, $searchList);
        $res = $query->paginate(request('perPage', 20));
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
        $entry->boxes->each(function ($box) use ($entry) {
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
                $item['canUseRobot'] = false;
                $warehouseStorage = $shelveManager->getAvailableWarehouseStorage();
                if ($warehouseStorage && $warehouseStorage['can_count'] > 0) {
                    $item['canUseRobot'] = true;
                }
            }
        });
        return $this->response($entry);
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
}
