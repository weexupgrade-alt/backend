<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Exceptions\LogicException;
use App\Helper;
use App\InventoryLog;
use App\ModelLog;
use App\Services\Inventory\Logger\BulkScatteredPutAwayLogBuilder;
use App\Services\Inventory\Logger\BulkWarehouseInventoryLogger;
use App\Traits\RoleUser;
use Illuminate\Http\Request;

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
     * @param Request $request
     * 查询
     */
    public function query(Request $request)
    {
        $barCode = $request->input('barCode', null);
        $warehouseId = $request->input('warehouseId', null);
        if (empty($warehouseId)) {
            return $this->response([], '请选择仓库', 422);
        }
        if (empty($barCode)) {
            return $this->response([], '请填写barCode', 422);
        }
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
        foreach ($batches as $batch) {
            $container_id = $batch->box->container->id;
            if (isset($containers[$container_id])) {
                $containers[$container_id]['mounted_count'] += $batch->mounted_count;
            } else {
                $containers[$container_id] = $batch->box->container;
                $containers[$container_id]['mounted_count'] = $batch->mounted_count;
                $containers[$container_id]['source_chinese'] = $this->container_source[$batch->box->container->source];
            }
        }
        $data = [
            'commodity' => $commodity,
            'containers' => array_values($containers),
        ];
        return $this->response($data);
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
        $bulkCommodity = BulkCommodity::findOrFail($commodity_id);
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
        \DB::transaction(function () use ($container_id, $commodity_id, $box_items, $count) {
            $commodity = BulkCommodity::findOrFail($commodity_id);
            /** @var BulkWarehouseStorage $container */
            $container = $box_items->first()->container();
            $before_count = $this->beforeCount($commodity_id, $container->warehouse_id);
            try {
                $left_count = $count;
                foreach ($box_items as $box_item) { //按照先进先出原则，减去数量
                    if ($left_count == 0) {
                        break;
                    }
                    $deduceCount = $box_item->mounted_count > $left_count ? $left_count : $box_item->mounted_count; //这个批次减去的数量
                    $left_count = $left_count - $deduceCount;
                    $box_item->mounted_count -= $deduceCount;
                    $box_item->save();
                }
                $this->saveModelLog($commodity_id, $container_id, $before_count, 'deduce', $count);

                $log = "储位:{$container_id},类型:{$container->type},来源:{$container->source},商品:{$commodity_id},下架数量{$count}";
                Helper::writeLog('bulk-scatter', $log);

                //如果都已经走完了，尝试释放 box
                if ($box_items->sum('mounted_count') == 0) {
                    $box_items->each(function ($item) {
                        // 因为 box 和 item 为一对多的关系，也许 box 已经被之前的 item 释放了，所以这里判断下，避免出现 box 为 null的情况
                        if ($item->box) {
                            $item->box->tryRelease();
                        }
                    });

                    //如果 container 里 box 都空了，释放 container
                    if ($container->storageBoxes()->count() == 0) {
                        $container->tryRelease();
                    }
                }

                // 减少仓库统计总数
                $commodity->deduceWarehouseMountedCount($count, $container->warehouse_id);
            } catch (LogicException $exception) {
                throw new LogicException($exception->getMessage());
            }
        });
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
        \DB::transaction(function () use ($count, $container_id, $commodity_id) {
            try {
                $commodity = BulkCommodity::findOrFail($commodity_id);
                // 找到该储位的 所有box_items，按 put_on_at 倒序，因为要上架到最新的批次中
                $box_items = BulkStorageBoxItem::where([
                    'commodity_id' => $commodity_id
                ])->with('box', 'box.container')
                    ->where('mounted_count', '>', 0)
                    ->orderBy('put_on_at', 'desc')->get()
                    ->filter(function ($item) use ($container_id) {
                        return $item->container()->id == $container_id;
                    });
                $container = $box_items->first()->container();
                $before_count = $this->beforeCount($commodity_id, $container->warehouse_id);
                $puton_item = $box_items->first(); //上架到最新一个批次中
                $puton_item->count += $count;
                $puton_item->mounted_count += $count;
                $puton_item->save();
                $log = "储位:{$container_id},类型:{$container->type},来源:{$container->source},商品:{$commodity_id},上架到批次:{$puton_item->id},数量{$count}";
                Helper::writeLog('bulk-scatter', $log);
                // 增加仓库统计总数
                $commodity->addWarehouseMountedCount($count, $container->warehouse_id);

                //写出入库日志
                $this->saveModelLog($commodity_id, $container_id, $before_count, 'add', $count);
            } catch (LogicException $exception) {
                throw new LogicException($exception->getMessage());
            }
        });
        return $this->response([], '零星上架成功');
    }

    /**
     * 保存出入库日志
     */
    private function saveModelLog($commodity_id, $container_id, $before_count, $type, $count): void
    {
        /** @var BulkWarehouseStorage $container */
        $container = BulkWarehouseStorage::find($container_id);

        /** @var BulkCommodity $bulk_commodity */
        $bulk_commodity = BulkCommodity::find($commodity_id);
        //之所以在这里重新取 box_items，因为这里要获取上下架前数量，之前的box_item是按照储位过滤了的，不一定全，这里取指定 warehouse 的所有 box_items
        $params = [
            'event' => InventoryLog::EVENT_BULK_SCATTERED_CHANGE,
            'warehouse_id' => $container->warehouse_id,
            'change_method' => InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
            'add_quantity' => $type == 'add' ? $count : 0,
            'deduce_quantity' => $type == 'deduce' ? $count : 0,
            'before_quantity' => $before_count,
            'after_quantity' => $type == 'add' ? $before_count + $count : $before_count - $count,
            'commodity_id' => $commodity_id,
            'commodity_name' => $bulk_commodity->declareChineseName,
            'commodity_barcode' => $bulk_commodity->barCode,
            'user_id' => $bulk_commodity->user_id,
            'container_id' => $container->id,
            'container' => $container->container_id,
        ];

        $logger = new BulkWarehouseInventoryLogger();
        $logger->setMeta([]);
        $logger->setBulkCommodity($bulk_commodity);
        $logger->setBeforeQuantity($before_count);
        $type == 'add' && $logger->setAddQuantity($count);
        $type == 'deduce' && $logger->setDeduceQuantity($count);
        $logger->setContainerId($container->id);
        $logger->setContainers($container->container_id);
        $logger->setWarehouseId($container->warehouse_id);
        $builder = new BulkScatteredPutAwayLogBuilder();
        $builder->setChangedLog($logger);
        $builder->setOldLog($params);
        $builder->saveLog();
    }

    /**
     * 取得上下架之前的数量
     */
    public function beforeCount($commodity_id, $warehouse_id)
    {
        $box_items = BulkStorageBoxItem::where([
            'commodity_id' => $commodity_id
        ])->with('box', 'box.container')->orderBy('put_on_at', 'desc')->get()
            ->filter(function ($item) use ($warehouse_id) {
                return $item->container()->warehouse_id == $warehouse_id;
            });
        return $box_items->sum('mounted_count');
    }
}
