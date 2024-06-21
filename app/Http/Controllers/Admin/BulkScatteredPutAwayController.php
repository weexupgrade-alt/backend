<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkStorageBoxItem;
use App\BulkWarehouseBox;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Helper;
use App\Http\Requests\Admin\BulkScatteredPutAwayController\QueryRequest;
use App\Services\Inventory\Manager\BulkScatteredOutboundManager;
use App\Services\Inventory\Manager\BulkScatteredPutAwayManager;
use App\Services\Inventory\Manager\ScatteredShelvesManager;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Traits\RoleUser;
use App\WarehousesStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * 大宗商品，零星上下架
 */
class BulkScatteredPutAwayController extends BaseController
{
    private $container_source = [
        BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY => '退仓',
        BulkWarehouseStorage::SOURCE_FROM_COMMODITY => '小转大',
        BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY => '头程入库',
        BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY => '零星上架',
    ];

    /**
     * @param QueryRequest $request
     * 查询
     */
    public function query(QueryRequest $request)
    {
        $barCode = $request->input('barCode', null);
        $warehouseId = $request->input('warehouseId', null);
        $whereCommodity = ['barCode' => $barCode];
        //找到对应商品
        $commodity = BulkCommodity::where($whereCommodity)->first();
        if (empty($commodity)) {
            return $this->response([], '条码对应商品不存在', 422);
        }
        //找到对应的批次
        $batches = BulkStorageBoxItem::where([
            'commodity_id' => $commodity->id,
        ])->where('mounted_count', '>', 0)
            ->with('box', 'box.container')->get()->filter(function ($item) use ($warehouseId) {
                if ($item->container()->warehouse_id != $warehouseId) {
                    return false;
                }
                //只能上下架到非转运头程 或 小转大来源 的储位 或者退仓储位
                return $item->container()->source == BulkWarehouseStorage::SOURCE_FROM_COMMODITY ||
                    (in_array($item->container()->type, [BulkWarehouseStorage::TYPE_BOX, BulkWarehouseStorage::TYPE_TRUCK])
                        && $item->container()->source == BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY) ||
                    $item->container()->source == BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY || $item->container()->source == BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY;
            });
        if ($batches->count() == 0) {
            return $this->response([
                'commodity' => $commodity,
                'containers' => [],
            ], '没有符合条件的储位');
        }

        //根据批次提取出储位
        $containers = [];
        /** @var BulkStorageBoxItem $batch */
        foreach ($batches as $batch) {
            $container_id = $batch->box->container->id;
            if (isset($containers[$container_id])) {
                $containers[$container_id]['mounted_count'] += $batch->mounted_count;
            } else {
                $containers[$container_id] = $batch->box->container;
                $containers[$container_id]['mounted_count'] = $batch->mounted_count;
                $containers[$container_id]['source_chinese'] = $this->container_source[$batch->box->container->source];
                // 储位编号返货 join_container_id
                $containers[$container_id]['container_id'] = $batch->box->container->join_container_id;
            }
        }
        $data = [
            'commodity' => $commodity,
            'containers' => array_values($containers),
        ];
        return $this->response($data);
    }

    public function shelves(Request $request)
    {
        $res = '';
        // 验证上架数据
        Validator::make(
            $request->all(),
            StorageManager::validateShelvesArray(),
            StorageManager::validateShelvesErrorMessageArray()
        )->validate();
        $shelvesData = $request->input('shelves_data', null);
        if (empty($shelvesData) || !is_array($shelvesData)) {
            return $this->response([], '上架数据不存在，或者格式错误', 400);
        }
        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', Commodity::currentWarehouse());

        /**
         * 大宗货物独有逻辑，大宗货物不能上架流通区
         */
        StorageManager::tempBulkEntriesPutAwayNotRack($shelvesData);

        // 执行上架操作之前，锁定准备上架的这批储位
        $storageNumberList = collect($shelvesData)->pluck('storage_area', 'container_id')->toArray();
        $storageManager = new StorageManager();
        // 查看 是否有其他管理员正在执行上架操作
        $storageManager->batchStorageIsLock($storageNumberList, $warehouseId);

        try {
            DB::transaction(function () use (&$res, $storageNumberList, $storageManager, $warehouseId, $shelvesData) {
                // 进行尝试占用的判断，查看这批上架是否符合规范
                WarehousesStorage::tryHoldJudge($shelvesData, $warehouseId);
                // 储位排他锁
                $storageManager->exclusiveBatchStorageLock(
                    StorageManager::SOURCE_TYPE_SCATTER_PUTAWAY,
                    0,
                    '',
                    \auth()->id(),
                    $warehouseId,
                    $shelvesData
                );
                // 执行上架，增加库存
                $res = BulkScatteredPutAwayManager::putAway($shelvesData, $warehouseId);

                // 解除储位锁定
                $storageManager->batchStorageDeleteLock($storageNumberList, $warehouseId, StorageManager::SOURCE_TYPE_SCATTER_PUTAWAY);
            });
        } catch (\Throwable $e) {
            // 解除储位锁定
            $storageManager->batchStorageDeleteLock($storageNumberList, $warehouseId, StorageManager::SOURCE_TYPE_SCATTER_PUTAWAY);
            // 记录下系统级异常错误信息
            if ($e instanceof \Exception) {
                Helper::writeLog('warehouse_3_0_error_info', json_encode(['大宗零星上架异常', $e->getMessage(), $e->getTraceAsString()]));
            }
            throw $e;
        }

        return $this->response($res);
    }

    public function change(Request $request)
    {
        $changeMethod = $request->input('change-method');
        $count = $request->input('count');
        $container_id = $request->input('container_id', null);
        $commodity_id = $request->input('commodity_id', null);
        $warehouse_id = $request->input('warehouse_id', null);
        if (empty($changeMethod) || !in_array($changeMethod, ['add', 'deduce'])) {
            return $this->response([], '选择上架或下架', 422);
        }
        if (empty($count) || $count <= 0) {
            return $this->response([], '请填写数量', 422);
        }
        if (empty($warehouse_id)) {
            return $this->response([], '请提交仓库id', 422);
        }
        if (empty($commodity_id)) {
            return $this->response([], '请传入要上下架的产品', 422);
        }
        // 如果不是特殊管理员，则必须传入储位id
        if (!RoleUser::isSpecialAdmin() && empty($container_id)) {
            return $this->response([], '请传入储位id', 422);
        }
        // 及时是特殊管理员，但如果是下架，也必须传入储位 id
        if (RoleUser::isSpecialAdmin() && $changeMethod == 'deduce' && empty($container_id)) {
            return $this->response([], '请传入储位id', 422);
        }

        //不能上架到退仓储位
        if ($changeMethod == 'add' && !empty($container_id) && BulkWarehouseStorage::find($container_id)->source == BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY) {
            return $this->response([], '不能上架到退仓储位', 422);
        }
        if ($changeMethod == 'add') {
            // 如果是超级管理员，可以分配新储位
            if (RoleUser::isSpecialAdmin() && empty($container_id)) {
                try {
                    BulkWarehouseStorage::scatterPutawayWithNewContainer($commodity_id, $warehouse_id, $count, [
                        'commodity_id' => $commodity_id,
                        'warehouse_id' => $warehouse_id,
                        'count' => $count,
                        'from' => 'special_admin_scatter_putaway',
                    ]);
                    return $this->response([], '零星上架成功，上架到新储位');
                } catch (\Exception $e) {
                    return $this->response([], $e->getMessage(), 422);
                }
            } else {
                return $this->add($commodity_id, $container_id, $count);
            }
        } elseif ($changeMethod == 'deduce') {
            return $this->deduce($commodity_id, $container_id, $count);
        }
    }

    /**
     * @param $commodity_id
     * @param $container_id
     * @param $count
     * @return \Illuminate\Http\JsonResponse
     */
    public function deduce($commodity_id, $container_id, $count): \Illuminate\Http\JsonResponse
    {
        // 先校验，除去锁定的库存，够不够扣减
        /** @var BulkCommodity $bulkCommodity */
        $bulkCommodity = BulkCommodity::findOrFail($commodity_id);

        /** @var BulkWarehouseStorage $container */
        $container = BulkWarehouseStorage::find($container_id);
        $availableCount = $bulkCommodity->availableCount($container->warehouse_id);
        if ($count > $availableCount) {
            return $this->response([], '没有足够库存(只能从非转运储位,且未锁定部分扣减库存)，当前库存:' . $availableCount, 400);
        }
        $box_items = BulkStorageBoxItem::where([
            'commodity_id' => $commodity_id
        ])->with('box', 'box.container')
            ->where('mounted_count', '>', 0)
            ->orderBy('put_on_at', 'asc')->get() //因为先进先出的原则，先从最老的批次扣减
            ->filter(function ($item) use ($container_id) {
                return $item->container()->id == $container_id;
            });
        $current_count = $box_items->sum('mounted_count');
        // 再校验要扣减的储位，有无足够库存
        if ($current_count < $count) {
            return $this->response([], "没有足够库存，当前库存:{$current_count} ", 422);
        }

        $bulkWarehouseBox = BulkWarehouseBox::outboundBuild(
            ['commodity' => $bulkCommodity, 'count' => $count],
            $container->warehouse_id,
            BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY,
            false,
            $container->id
        );
        $bulkWarehouseBox->setMeta('commodity', $bulkCommodity);

        $inventoryManager = new BulkScatteredOutboundManager($bulkWarehouseBox);
        $inventoryManager->doInventory();

        return $this->response([], '零星下架成功');
    }

    /**
     * @param $commodity_id
     * @param $container_id
     * @param $count
     * @return \Illuminate\Http\JsonResponse
     */
    private function add($commodity_id, $container_id, $count): \Illuminate\Http\JsonResponse
    {
        // 找到该储位的 所有box_items，按 put_on_at 倒序，因为要上架到最新的批次中，取第一个做为要上架的 boxItem
        /** @var BulkStorageBoxItem $putOnItem */
        $putOnItem = BulkStorageBoxItem::query()
            ->where([
                'commodity_id' => $commodity_id
            ])
            ->with('box', 'box.container')
            ->where('mounted_count', '>', 0)
            ->orderBy('put_on_at', 'desc')->get()
            ->filter(function ($item) use ($container_id) {
                return $item->container()->id == $container_id;
            })
            ->first();


        /** @var BulkWarehouseStorage $container */
        $container = $putOnItem->container();

        /** @var BulkCommodity $commodity */
        $commodity = $putOnItem->commodity;

        $bulkWarehouseBox = BulkWarehouseBox::putAwayBuild(
            [
                'commodity' => $commodity,
                'count' => $count
            ],
            $container->warehouse_id,
            BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY,
            null,
            false,
            false,
            $container->id
        );

        // 标记 boxId
        $bulkWarehouseBox->setMeta('boxId', $putOnItem->box_id);
        $bulkWarehouseBox->setMeta('commodity', $commodity);

        $inventoryManager = new BulkScatteredPutAwayManager($bulkWarehouseBox);
        $inventoryManager->doInventory();

        return $this->response([], '零星上架成功');
    }
}
