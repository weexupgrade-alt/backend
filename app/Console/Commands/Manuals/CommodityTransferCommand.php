<?php

namespace App\Console\Commands\Manuals;

use App\AdminUser;
use App\Commodity;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStorageTask;
use App\Services\Business\BusinessEvents\BusinessEventsInventory;
use App\Warehouse;
use App\WarehouseStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

// @codingStandardsIgnoreStart

/**
 * 执行方式
 *      1.先提前根据转入规则生成转入储位的数据：
 *              php artisan commodity:transfer-import --file=transfer_1117.csv --rule=rule2
 *              然后把输出的日志数据放到一个csv文件里。用做下一步来执行转移
 *      2.执行转移
 *              php artisan commodity:transfer-import --file=transfer_console_1117.csv
 */
class CommodityTransferCommand extends Command
{
    protected $signature = 'commodity:transfer-import {--file=} {--rule=} {--all_mount_count=0}';

    protected $description = '产品库内转移批量处理';

    public function handle(): void
    {
        $file = $this->option('file');
        $rule = $this->option('rule');

        if (!$file) {
            $this->error('请指定文件路径');
            return;
        }

        if ($rule) {
            if (!method_exists($this, $rule)) {
                $this->error('规则' . $rule . '不存在');
                return;
            }
        }

        try {
            /** @psalm-suppress InvalidScalarArgument */
            Storage::put("commodity_transfer_import.csv", file_get_contents($file));
        } catch (\Exception $e) {
            $this->error('文件下载失败');
            return;
        }

        $csvFileName = storage_path('app/commodity_transfer_import.csv');
        $handle = fopen($csvFileName, "r");
        $sheets = [];
        while ($row = fgetcsv($handle, 0, ",")) {
            $sheets[] = $row;
        }
        fclose($handle);

        $data = $sheets;
        // 去掉第一行，因为第一行是表头
        array_shift($data);
        $this->line("共有" . count($data) . "条数据需要处理");

        if ($rule) {
            call_user_func([$this, $rule], $data);
        } else {
            $transferAllMountCount = intval($this->option('all_mount_count')); //是否转移储位所有库存
            $transferAllMountCount = $transferAllMountCount > 0;
            $this->transferStart($data, $transferAllMountCount);
        }
        Storage::delete("commodity_transfer_import.csv");
    }

    /**
     *  //同区转移
     *  在10001-16000之间就是有储位的 转移的话就给并到一起
     *  在10001-16000之间没有储位，则在10001-16000之间取最小空闲储位来放
     * @return void
     */
    public function rule1($data)
    {
        $newStorages = [];
        foreach ($data as $item) {
            $barCode = $item[1];
            $warehouseId = $item[0];
            $count = $item[2];
            $fromArea = $item[3];
            if ($fromArea == '密集区') {
                $fromArea = 'stack';
            } elseif ($fromArea == '流通区') {
                $fromArea = 'rack';
            }
            $fromContainerId = $item[4];
            $toArea = $item[5];
            if ($toArea == '密集区') {
                $fromArea = 'stack';
            } elseif ($toArea == '流通区') {
                $fromArea = 'rack';
            }
            $toContainerId = $item[6];
            $orderArea = $item[7];

            $commodity = Commodity::query()->where([
                'barCode' => $barCode,
            ])->first();
            if (!$commodity) {
                $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$toArea},{$toContainerId},{$orderArea}");
                $this->error('条码为' . trim($barCode) . '的商品不存在');
                continue;
            }
            //检查对应储位库存是否足够
            $fromContainer = WarehouseStorage::query()->where([
                'storage_area' => $fromArea,
                'warehouse_id' => $warehouseId,
                'container_id' => $fromContainerId,
                'commodity_id' => $commodity->id,
            ])->first();
            if (!$fromContainer) {
                $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$toArea},{$toContainerId},{$orderArea}");
                $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转出储位：" . $fromArea . '-' . $fromContainerId . '不存在，请检查');
                continue;
            }
            if ($fromContainer->storageCommodity()->sum('mounted_count') < $count) {
                $realCount = $fromContainer->storageCommodity()->sum('mounted_count');
                $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$toArea},{$toContainerId},{$orderArea}");
                $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转出储位：" . $fromArea . '-' . $fromContainerId . '剩余库存不足' . $count . '(' . $realCount . ')' . '，请检查');
                continue;
            }

            if ($toContainerId && $toArea) {
                $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$toArea},{$toContainerId},{$orderArea}");
                continue;
            }
            //同区转移
            //在10001-16000之间就是有储位的 转移的话就给并到一起
            //在10001-16000之间没有储位，则在10001-16000之间取最小空闲储位来放
            $existStorageLists = WarehouseStorage::query()->where([
                'storage_area' => $fromArea,
                'warehouse_id' => $warehouseId,
                'commodity_id' => $commodity->id,
            ])->whereRaw('container_id::int <= 16000 and container_id::int > 10000')
                ->orderByRaw('container_id::int asc')->get();
            if ($existStorageLists->isEmpty()) {
                $freeQuery = WarehouseStorage::query()->where([
                    'storage_area' => $fromArea,
                    'warehouse_id' => $warehouseId,
                ])->whereNull('commodity_id')
                    ->whereRaw('container_id::int <= 16000 and container_id::int > 10000')
                    ->orderByRaw('container_id::int asc');
                if (isset($newStorages[$warehouseId][$fromArea])) {
                    $freeQuery->whereNotIn('container_id', $newStorages[$warehouseId][$fromArea]);
                }
                $freeStorage = $freeQuery->first();
                if ($freeStorage) {
                    $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$freeStorage->storage_area},{$freeStorage->container_id},{$orderArea}");
                    if (!isset($newStorages[$freeStorage->warehouse_id][$freeStorage->storage_area][$freeStorage->container_id])) {
                        $newStorages[$freeStorage->warehouse_id][$freeStorage->storage_area][$freeStorage->container_id] = $freeStorage->container_id;
                    }
                } else {
                    $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$orderArea},{$toContainerId},{$orderArea}");
                    $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转出储位：" . $fromArea . '-' . $fromContainerId . '没有空闲储位，请检查');
                }
            } else {
                $isFind = false;
                foreach ($existStorageLists as $storageInfo) {
                    if ($storageInfo->storageCommodity()->sum('mounted_count') + $count <= $storageInfo->maxcount) {
                        $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$storageInfo->storage_area},{$storageInfo->container_id},{$orderArea}");
                        $isFind = true;
                        break;
                    }
                }
                if (!$isFind) {
                    $freeQuery = WarehouseStorage::query()->where([
                        'storage_area' => $fromArea,
                        'warehouse_id' => $warehouseId,
                    ])->whereNull('commodity_id')
                        ->whereRaw('container_id::int <= 16000 and container_id::int > 10000')
                        ->orderByRaw('container_id::int asc');
                    if (isset($newStorages[$warehouseId][$fromArea])) {
                        $freeQuery->whereNotIn('container_id', $newStorages[$warehouseId][$fromArea]);
                    }
                    $freeStorage = $freeQuery->first();
                    if ($freeStorage) {
                        $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$freeStorage->storage_area},{$freeStorage->container_id},{$orderArea}");
                        if (!isset($newStorages[$freeStorage->warehouse_id][$freeStorage->storage_area][$freeStorage->container_id])) {
                            $newStorages[$freeStorage->warehouse_id][$freeStorage->storage_area][$freeStorage->container_id] = $freeStorage->container_id;
                        }
                    } else {
                        $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$orderArea},{$toContainerId},{$orderArea}");
                        $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转出储位：" . $fromArea . '-' . $fromContainerId . '没有空闲储位，请检查');
                    }
                }
            }
        }
    }

    /**
     *  跨区转移
     *    转到密集区10000-16000之间
     *   在10001-16000之间就是有储位的 转移的话就给并到一起
     *   在10001-16000之间没有储位，则在10001-16000之间取最小空闲储位来放
     * @return void
     */
    public function rule2($data)
    {
        $newStorages = [];
        foreach ($data as $item) {
            $barCode = $item[1];
            $warehouseId = $item[0];
            $count = $item[2];
            $fromArea = $item[3];
            if ($fromArea == '密集区') {
                $fromArea = 'stack';
            } elseif ($fromArea == '流通区') {
                $fromArea = 'rack';
            }
            $fromContainerId = $item[4];
            $toArea = $item[5];
            if ($toArea == '密集区') {
                $fromArea = 'stack';
            } elseif ($toArea == '流通区') {
                $fromArea = 'rack';
            }
            $toContainerId = $item[6];
            $orderArea = $item[7];
            //全部修改成密集区发货
            if (!$orderArea) {
                $orderArea = 'stack';
            }

            $commodity = Commodity::query()->where([
                'barCode' => $barCode,
            ])->first();
            if (!$commodity) {
                $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$toArea},{$toContainerId},{$orderArea}");
                $this->error('条码为' . trim($barCode) . '的商品不存在');
                continue;
            }
            //检查对应储位库存是否足够
            $fromContainer = WarehouseStorage::query()->where([
                'storage_area' => $fromArea,
                'warehouse_id' => $warehouseId,
                'container_id' => $fromContainerId,
                'commodity_id' => $commodity->id,
            ])->first();
            if (!$fromContainer) {
                $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$toArea},{$toContainerId},{$orderArea}");
                $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转出储位：" . $fromArea . '-' . $fromContainerId . '不存在，请检查');
                continue;
            }
            if ($fromContainer->storageCommodity()->sum('mounted_count') < $count) {
                $realCount = $fromContainer->storageCommodity()->sum('mounted_count');
                $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$toArea},{$toContainerId},{$orderArea}");
                $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转出储位：" . $fromArea . '-' . $fromContainerId . '剩余库存不足' . $count . '(' . $realCount . ')' . '，请检查');
                continue;
            }

            if ($toContainerId && $toArea) {
                $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$toArea},{$toContainerId},{$orderArea}");
                continue;
            }
            //跨区转移
            //转到密集区10000-16000之间
            //在10001-16000之间就是有储位的 转移的话就给并到一起
            //在10001-16000之间没有储位，则在10001-16000之间取最小空闲储位来放
            $existStorageLists = WarehouseStorage::query()->where([
                'storage_area' => $orderArea,
                'warehouse_id' => $warehouseId,
                'commodity_id' => $commodity->id,
            ])->whereRaw('container_id::int <= 16000 and container_id::int > 10000')
                ->orderByRaw('container_id::int asc')->get();
            if ($existStorageLists->isEmpty()) {
                $freeQuery = WarehouseStorage::query()->where([
                    'storage_area' => $orderArea,
                    'warehouse_id' => $warehouseId,
                ])->whereNull('commodity_id')
                    ->whereRaw('container_id::int <= 16000 and container_id::int > 10000')
                    ->orderByRaw('container_id::int asc');
                if (isset($newStorages[$warehouseId][$orderArea])) {
                    $freeQuery->whereNotIn('container_id', $newStorages[$warehouseId][$orderArea]);
                }
                $freeStorage = $freeQuery->first();
                if ($freeStorage) {
                    $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$freeStorage->storage_area},{$freeStorage->container_id},{$orderArea}");
                    if (!isset($newStorages[$freeStorage->warehouse_id][$freeStorage->storage_area][$freeStorage->container_id])) {
                        $newStorages[$freeStorage->warehouse_id][$freeStorage->storage_area][$freeStorage->container_id] = $freeStorage->container_id;
                    }
                } else {
                    $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$toArea},{$toContainerId},{$orderArea}");
                    $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转出储位：" . $fromArea . '-' . $fromContainerId . '没有空闲储位，请检查');
                }
            } else {
                $isFind = false;
                foreach ($existStorageLists as $storageInfo) {
                    if ($storageInfo->storageCommodity()->sum('mounted_count') + $count <= $storageInfo->maxcount) {
                        $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$storageInfo->storage_area},{$storageInfo->container_id},{$orderArea}");
                        $isFind = true;
                        break;
                    }
                }
                if (!$isFind) {
                    $freeQuery = WarehouseStorage::query()->where([
                        'storage_area' => $orderArea,
                        'warehouse_id' => $warehouseId,
                    ])->whereNull('commodity_id')
                        ->whereRaw('container_id::int <= 16000 and container_id::int > 10000')
                        ->orderByRaw('container_id::int asc');
                    if (isset($newStorages[$warehouseId][$orderArea])) {
                        $freeQuery->whereNotIn('container_id', $newStorages[$warehouseId][$orderArea]);
                    }
                    $freeStorage = $freeQuery->first();
                    if ($freeStorage) {
                        $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$freeStorage->storage_area},{$freeStorage->container_id},{$orderArea}");
                        if (!isset($newStorages[$freeStorage->warehouse_id][$freeStorage->storage_area][$freeStorage->container_id])) {
                            $newStorages[$freeStorage->warehouse_id][$freeStorage->storage_area][$freeStorage->container_id] = $freeStorage->container_id;
                        }
                    } else {
                        $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$toArea},{$toContainerId},{$orderArea}");
                        $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转出储位：" . $fromArea . '-' . $fromContainerId . '没有空闲储位，请检查');
                    }
                }
            }
        }
    }


    /**
     * 规则3:处理格式：库位,所在层,储位号码,条码,产品数量 成 transferStart 方法可识别的格式。方便来库存转移
     * @param $data
     * @return mixed|void
     */
    public function rule3($data)
    {
        $warehouseId = 2; //默认为 CA1 仓库
        $toArea = 'stack'; //转入默认都为密集区
        $commodityNeedStorageTotals = [];
        $commodityModels = [];
        $needData = [];
        //格式：库位,所在层,储位号码,条码,产品数量
        foreach ($data as $k => $item) {
            $line = $k + 1;
            if (count($item) < 4) {
                $this->error('行号：' . $line . '，格式错误');
                continue;
            }
            $containerId = $item[2]; // 装入的储位
            $barCode = $item[3]; // 产品条码
            $count = $item[4]; // 转移数量
            if (!trim($barCode)) {
                $this->error('行号：' . $line . '，条码不能为空');
                continue;
            }
            if (intval(trim($containerId)) <= 0) {
                $this->error('条码:' . trim($barCode) . '，行号：' . $line . '，转出储位：' . $containerId . '不能为空');
                continue;
            }
            $containerId = intval(trim($containerId));
            if (intval(trim($count)) <= 0) {
                $this->error('条码:' . trim($barCode) . '，行号：' . $line . '，转移数量不能小于0');
                continue;
            }
            $count = intval(trim($count));

            $commodity = Commodity::query()->where([
                'barCode' => trim($barCode),
            ])->first();
            if (!$commodity) {
                $this->error('条码:' . trim($barCode) . '，行号：' . $line . '， 产品不存在' . '，行号：' . $line);
                continue;
            }
            $barCode = trim($barCode);

            //检查转入储位是否被占用
            $toStorage = WarehouseStorage::query()->where([
                'warehouse_id' => $warehouseId,
                'container_id' => $containerId,
                'storage_area' => $toArea,
            ])->first();
            if (!$toStorage) {
                $this->error('条码:' . trim($barCode) . '，行号：' . $line . '，转出储位：' . $containerId . '不存在');
                continue;
            }
            //检查转入储位是否被占用
            if ($toStorage->commodity_id) {
                if ($toStorage->commodity_id != $commodity->id) {
                    $this->error('条码:' . trim($barCode) . '，行号：' . $line . '，转出储位：' . $containerId . '已被其它产品占用');
                    continue;
                }
            }

            //记录每个产品需要转移的总库存数
            if (!isset($commodityNeedStorageTotals[$barCode])) {
                $commodityNeedStorageTotals[$barCode] = $count;
            } else {
                $commodityNeedStorageTotals[$barCode] += $count;
            }
            $commodityModels[$barCode] = $commodity;
            $needData[$barCode][] = [
                'warehouse_id' => $warehouseId,     //仓库id
                'commodity_id' => $commodity->id,   //产品id
                'container_id' => $containerId,     //转入的储位
                'storage_area' => $toArea,          //转入区域
                'storage' => $toStorage,            //转入的储位
                'count' => $count,                  //转移数量
                'line' => $line,                    //行号
            ];
        }
        //检查转出的总库存是否满足，剩余库存不足够时，则剩余有多少，就全部转移过去
        foreach ($needData as $barCode => $items) {
            $commodity = $commodityModels[$barCode] ?? null;
            if (!$commodity) {
                $this->error('条码:' . trim($barCode) . '不存在');
                continue;
            }
            $commodityMountedCount = $commodity->warehouseMountedCountRealTime($warehouseId);
            $oldCommodityMountedCount = $commodityMountedCount;
            $realMountedCount = 0;
            foreach ($items as $itemKey => $item) {
                $lastMountedCount = $commodityMountedCount;
                $commodityMountedCount -= $item['count'];
                if ($commodityMountedCount < 0) {
                    if ($realMountedCount > 0) {
                        //剩余库存不足够时，则剩余有多少，就全部转移过去
                        if ($lastMountedCount > 0) {
                            $needData[$barCode][$itemKey]['count'] = $lastMountedCount;
                            $this->error('条码:' . trim($barCode) . '，行号：' . $item['line'] . '，剩余转出数量已经不足，剩余可转出数量为：'
                                . $lastMountedCount . '，需要转出数量为：' . $item['count']);
                        } else {
                            $this->error('条码:' . trim($barCode) . '，行号：' . $item['line'] . '，剩余可转出数量为：'
                                . $commodityMountedCount . '，不能处理转移，需要转出数量为：' . $item['count']);
                            unset($needData[$barCode][$itemKey]);
                        }

                    } else {
                        //第一次不满足，则把全部库存转移
                        if ($oldCommodityMountedCount <= 0) {
                            $this->error('条码:' . trim($barCode) . '，行号：' . $item['line'] . '，剩余可转出数量为：'
                                . $oldCommodityMountedCount . '，不能处理转移，需要转出数量为：' . $item['count']);
                            unset($needData[$barCode][$itemKey]);
                        } else {
                            $needData[$barCode][$itemKey]['count'] = $oldCommodityMountedCount;
                            $this->error('条码:' . trim($barCode) . '，行号：' . $item['line'] . '，转出数量已经不足，可转出数量为：' .
                                $oldCommodityMountedCount . '，需要转出数量为：' . $item['count']);
                        }
                    }
                } else {
                    $realMountedCount += $item['count'];
                }
            }
        }

        $transferData = [];
        //按先进先出的顺序对储位来匹配转出库存
        foreach ($needData as $barCode => $items) {
            $commodity = $commodityModels[$barCode];
            //获取此产品已有储位
            $containers = WarehouseStorageCommodityBacklog::getContainers(
                $commodity->id,
                $warehouseId,
                WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER
            );
            //获取此产品所有储位的可用库存
            $containersAll = [];
            foreach ($containers as $containerVal) {
                //获取此储位可用库存
                $storageCount = $containerVal->countFree();
                $containersAll[] = [
                    'container' => $containerVal,
                    'count' => $storageCount,
                ];
            }
            foreach ($items as $needItem) {
                $need = $needItem['count'];
                foreach ($containersAll as &$container) {
                    if ($need <= 0) {
                        break;
                    }
                    if ($container['count'] <= 0) {
                        continue;
                    }

                    // 当前储位可用库存数量
                    $canUse = min($need, $container['count']);

                    $transferData[] = [
                        'warehouse_id' => $warehouseId,
                        'barcode' => $barCode,
                        'commodity_id' => $commodity->id,
                        'count' => $canUse,
                        'from_area' => $container['container']->storage_area,
                        'from_containerId' => $container['container']->container_id,
                        'to_area' => $needItem['storage_area'],
                        'to_containerId' => $needItem['container_id'],
                        'order_area' => '',
                    ];

                    //扣减数量
                    $container['count'] -= $canUse;
                    $need -= $canUse;
                }
            }
        }

        //输出 格式：1 ，8100100019，1，stack，1002，stack，1003，""
        //仓库,产品条码,转移数量,转出储位区域,转出储位编号,转入储位区域,转入储位编号,产品发货区域（跨区转移变更发货区域需填写）
        if (!empty($transferData)) {
            $this->line("仓库,产品条码,转移数量,转出储位区域,转出储位编号,转入储位区域,转入储位编号,产品发货区域（跨区转移变更发货区域需填写）");
        }
        foreach ($transferData as $item) {
            $this->line("{$item['warehouse_id']},{$item['barcode']},{$item['count']},{$item['from_area']},{$item['from_containerId']},{$item['to_area']},{$item['to_containerId']},{$item['order_area']}");
        }
        return $transferData;
    }

    /**
     * 直接从旧储位转移到指定新储位上
     * 规则6:处理格式：旧区域,旧储位,楼层,新区域,新储位,楼层
     * @param $data
     * @return array
     */
    public function rule6($data)
    {
        $fromData = $transferData = [];
        $warehouseId = 1; //默认为 LI 仓库
        foreach ($data as $k => $item) {
            $line = $k + 1;
            if (count($item) < 4) {
                $this->error('行号：' . $line . '，格式错误');
                continue;
            }
            $fromContainerArea = trim($item[0]); // 转出储位区域
            $fromContainerId = intval(trim($item[1])); // 转出储位编号
            $toContainerArea = trim($item[3]); // 转入储位区域
            $toContainerId = intval(trim($item[4])); // 转入储位编号
            if (!$fromContainerArea || !$fromContainerId || !$toContainerArea || !$toContainerId) {
                $this->error('行号：' . $line . '，转出转入储位信息不能为空！转出储位：' . $fromContainerArea . '-' . $fromContainerId . '/转入储位：' . $toContainerArea . '-' . $toContainerId);
                continue;
            }
            $fromStorage = WarehouseStorage::query()->where([
                'warehouse_id' => $warehouseId,
                'container_id' => $fromContainerId,
                'storage_area' => $fromContainerArea,
            ])->first();
            if (!$fromStorage) {
                $this->error('行号：' . $line . '，转出(旧)储位：' . $fromContainerArea . '-' . $fromContainerId . ' 不存在');
                continue;
            }
            if (is_null($fromStorage->commodity_id)) {
                $this->error('行号：' . $line . '，转出(旧)储位：' . $fromContainerArea . '-' . $fromContainerId . ' 没有产品占用');
                continue;
            }
            if ($fromStorage->commodity_id == 0 && $fromStorage->is_transport) {
                $this->error('行号：' . $line . '，转出(旧)储位：' . $fromContainerArea . '-' . $fromContainerId . ' 是转运储位占用');
                continue;
            }
            $fromKey = $fromContainerArea . '-' . $fromContainerId;
            if (isset($fromData[$fromKey])) {
                $this->error('行号：' . $line . '，转出储位：' . $fromContainerArea . '-' . $fromContainerId . ' 已经在第' . $fromData[$fromKey]['line'] . '行被使用了，请检查');
                continue;
            }
            /*
            $existBackLog = WarehouseStorageCommodityBacklog::where([
                'commodity_id' => $fromStorage->commodity_id,
                'warehouse_id' => $warehouseId,
                'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
                'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER
            ])->get();
            //存在下架方案
            if ($fromStorage->backlogs()->sum('count') > 0 || $existBackLog->isNotEmpty()) {
                $commodity = $fromStorage->commodity;
                $barCode = $commodity ? $commodity->barCode : '';
                $this->error('行号：' . $line . '，转出(旧)储位：' . $fromContainerArea . '-' . $fromContainerId . '产品条码：' . $barCode . ' 存在下架方案，不能转移');
                continue;
            }
            */
            $fromData[$fromKey] = [
                'warehouse_id' => $warehouseId,
                'from_area' => $fromContainerArea,
                'from_containerId' => $fromContainerId,
                'to_area' => $toContainerArea,
                'to_containerId' => $toContainerId,
                'line' => $line,
            ];
        }
        $fromStorageRelease = [];
        foreach (array_keys($fromData) as $itemKey) {
            if (!isset($fromData[$itemKey])) {
                continue;
            }
            $item = $fromData[$itemKey];
            $line = $item['line'];
            $tmpWarehouseId = $item['warehouse_id'];
            $fromContainerArea = $item['from_area']; // 转出储位区域
            $fromContainerId = $item['from_containerId']; // 转出储位编号
            $toContainerArea = $item['to_area']; // 转入储位区域
            $toContainerId = $item['to_containerId']; // 转入储位编号
            $fromStorage = WarehouseStorage::query()->where([
                'warehouse_id' => $tmpWarehouseId,
                'container_id' => $fromContainerId,
                'storage_area' => $fromContainerArea,
            ])->first();
            if (!$fromStorage) {
                $this->error('行号：' . $line . '，转出(旧)储位：' . $fromContainerArea . '-' . $fromContainerId . ' 不存在');
                continue;
            }
            if (is_null($fromStorage->commodity_id)) {
                $this->error('行号：' . $line . '，转出(旧)储位：' . $fromContainerArea . '-' . $fromContainerId . ' 没有产品占用');
                continue;
            }
            //var_dump('----$fromStorageRelease--->'.var_export($fromStorageRelease,true));
            if (isset($fromStorageRelease[$toContainerArea . '-' . $toContainerId])) {
                $toStorage = new WarehouseStorage();
                $toStorage->commodity_id = null;
            } else {
                $toStorage = WarehouseStorage::query()->where([
                    'warehouse_id' => $tmpWarehouseId,
                    'container_id' => $toContainerId,
                    'storage_area' => $toContainerArea,
                ])->first();
                if (!$toStorage) {
                    $this->error('行号：' . $line . '，转入(新)储位：' . $toContainerArea . '-' . $toContainerId . ' 不存在');
                    continue;
                }
            }
            if (!is_null($toStorage->commodity_id) && $toStorage->commodity_id != $fromStorage->commodity_id) {
                $toKey = $toContainerArea . '-' . $toContainerId;
                if (!isset($fromData[$toKey])) {
                    $this->error('行号：' . $line . '，转入(新)储位：' . $toContainerArea . '-' . $toContainerId . ' 已被其它产品占用3333');
                    continue;
                }
                $cycleTransferData = $cycleKeys = $usedFreeStorage = [];
                $isCycleError = false;
                while (isset($fromData[$toKey])) {
                    /** @psalm-suppress ForbiddenCode */
                    var_dump('while=====>toKey：' . $toKey);
                    if (!in_array($toKey, $cycleKeys)) {
                        $cycleKeys[] = $toKey;
                    } else if (!empty($cycleTransferData)) {
                        //存在循环转移
                        //从系统里获取一个空闲储位
                        $freeStorageQuery = WarehouseStorage::query()->where([
                            'storage_area' => $fromContainerArea,
                            'warehouse_id' => $tmpWarehouseId,
                        ])->whereNull('commodity_id')
                            ->whereRaw('container_id::int <= 40000 and container_id::int > 30000');
                        /** @psalm-suppress TypeDoesNotContainType */
                        if (!empty($usedFreeStorage)) {  /** @phpstan-ignore-line */
                            $freeStorageQuery->whereNotIn('container_id', $usedFreeStorage);
                        }

                        $freeStorage = $freeStorageQuery->orderByRaw('container_id::int asc')->first();
                        if (!$freeStorage) {
                            $this->error('行号：' . $line . '，循环转移时，warehouseId：' . $tmpWarehouseId . '，转出储位区域：' . $fromContainerArea . '没有空闲储位了，请检查');
                            $isCycleError = true;
                            break;
                        }
                        if (!in_array($freeStorage->container_id, $usedFreeStorage)) {
                            $usedFreeStorage[] = $freeStorage->container_id;
                        }
                        //开头增加一条数据，把来源储位清空，增加一条转移把来源储位到空闲储位的数据
                        $addFreeTransfer = $cycleTransferData[0];
                        $addFreeTransfer['from_area'] = $cycleTransferData[0]['to_area'];
                        $addFreeTransfer['from_containerId'] = $cycleTransferData[0]['to_containerId'];
                        $addFreeTransfer['to_area'] = $freeStorage->storage_area;
                        $addFreeTransfer['to_containerId'] = $freeStorage->container_id;
                        $newFromStorage = WarehouseStorage::query()->where([
                            'warehouse_id' => $addFreeTransfer['warehouse_id'],
                            'container_id' => $addFreeTransfer['from_containerId'],
                            'storage_area' => $addFreeTransfer['from_area'],
                        ])->first();
                        if (!$newFromStorage) {
                            $this->error('行号：' . $line . '，循环转移时，转出(旧)储位：' . $addFreeTransfer['from_area'] . '-' . $addFreeTransfer['from_containerId'] . ' 不存在');
                            $isCycleError = true;
                            break;
                        }
                        $addFreeTransfer['count'] = $newFromStorage->storageCommodity()->sum('mounted_count');
                        array_unshift($cycleTransferData, $addFreeTransfer);
                        //替换循环转移把来源储位改成已转入的空闲储位
                        foreach ($cycleTransferData as $cKey => $cycleInfo) {
                            if ($cycleInfo['from_area'] == $addFreeTransfer['from_area'] && $cycleInfo['from_containerId'] == $addFreeTransfer['from_containerId'] &&
                                !($cycleInfo['to_area'] == $addFreeTransfer['to_area'] && $cycleInfo['to_containerId'] == $addFreeTransfer['to_containerId'])) {
                                $cycleTransferData[$cKey]['from_area'] = $freeStorage->storage_area;
                                $cycleTransferData[$cKey]['from_containerId'] = $freeStorage->container_id;
                            }
                        }
                        break;
                    }

                    $nextFrom = $fromData[$toKey];
                    $nextFromStorage = WarehouseStorage::query()->where([
                        'warehouse_id' => $nextFrom['warehouse_id'],
                        'container_id' => $nextFrom['from_containerId'],
                        'storage_area' => $nextFrom['from_area'],
                    ])->first();
                    if (!$nextFromStorage) {
                        $this->error('行号：' . $nextFrom['line'] . '，转出(旧)储位：' . $nextFrom['from_area'] . '-' . $nextFrom['from_containerId'] . ' 不存在');
                        $isCycleError = true;
                        break;
                    }
                    if (is_null($nextFromStorage->commodity_id)) {
                        $this->error('行号：' . $nextFrom['line'] . '，转出(旧)储位：' . $nextFrom['from_area'] . '-' . $nextFrom['from_containerId'] . ' 没有产品占用');
                        $isCycleError = true;
                        break;
                    }
                    if (isset($fromStorageRelease[$nextFrom['to_area'] . '-' . $nextFrom['to_containerId']])) {
                        $nextToStorage = new WarehouseStorage();
                        $nextToStorage->commodity_id = null;
                    } else {
                        $nextToStorage = WarehouseStorage::query()->where([
                            'warehouse_id' => $nextFrom['warehouse_id'],
                            'container_id' => $nextFrom['to_containerId'],
                            'storage_area' => $nextFrom['to_area'],
                        ])->first();
                        if (!$nextToStorage) {
                            $this->error('行号：' . $nextFrom['line'] . '，转入(新)储位：' . $nextFrom['to_area'] . '-' . $nextFrom['to_containerId'] . ' 不存在');
                            $isCycleError = true;
                            break;
                        }
                    }
                    if (!is_null($nextToStorage->commodity_id) && $nextToStorage->commodity_id != $nextFromStorage->commodity_id) {
                        if (!isset($fromData[$nextFrom['to_area'] . '-' . $nextFrom['to_containerId']])) {
                            $this->error('行号：' . $line . '，转入(新)储位：' . $nextFrom['to_area'] . '-' . $nextFrom['to_containerId'] . ' 已被其它产品占用');
                            $isCycleError = true;
                            break;
                        } else {
                            $commodity = $nextFromStorage->commodity;
                            /** @phpstan-ignore-next-line */
                            if (!$commodity) {
                                $this->error('行号：' . $nextFrom['line'] . '，转出(旧)储位：' . $nextFrom['from_area'] . '-' . $nextFrom['from_containerId'] . ' 的产品' . $nextFromStorage->commodity_id . '不存在');
                                $isCycleError = true;
                                break;
                            }
                            $tmpData = [
                                'warehouse_id' => $nextFrom['warehouse_id'],
                                'commodity_id' => $commodity->id,
                                'barcode' => $commodity->barCode,
                                'count' => $nextFromStorage->storageCommodity()->sum('mounted_count'),
                                'from_area' => $nextFrom['from_area'],
                                'from_containerId' => $nextFrom['from_containerId'],
                                'to_area' => $nextFrom['to_area'],
                                'to_containerId' => $nextFrom['to_containerId'],
                                'order_area' => '',
                                'line' => $nextFrom['line'],
                            ];
                            array_unshift($cycleTransferData, $tmpData);
                            $toKey = $nextFrom['to_area'] . '-' . $nextFrom['to_containerId'];
                        }
                    } else {
                        $commodity = $nextFromStorage->commodity;
                        /** @phpstan-ignore-next-line */
                        if (!$commodity) {
                            $this->error('行号：' . $nextFrom['line'] . '，转出(旧)储位：' . $nextFrom['from_area'] . '-' . $nextFrom['from_containerId'] . ' 的产品' . $nextFromStorage->commodity_id . '不存在');
                            $isCycleError = true;
                            break;
                        }
                        $tmpData = [
                            'warehouse_id' => $nextFrom['warehouse_id'],
                            'commodity_id' => $commodity->id,
                            'barcode' => $commodity->barCode,
                            'count' => $nextFromStorage->storageCommodity()->sum('mounted_count'),
                            'from_area' => $nextFrom['from_area'],
                            'from_containerId' => $nextFrom['from_containerId'],
                            'to_area' => $nextFrom['to_area'],
                            'to_containerId' => $nextFrom['to_containerId'],
                            'order_area' => '',
                            'line' => $nextFrom['line'],
                        ];
                        array_unshift($cycleTransferData, $tmpData);
                        if (!isset($fromData[$nextFrom['to_area'] . '-' . $nextFrom['to_containerId']])) {
                            break;
                        } else {
                            $toKey = $nextFrom['to_area'] . '-' . $nextFrom['to_containerId'];
                        }
                    }
                }

                if (!$isCycleError) {
                    foreach ($cycleTransferData as $cycleData) {
                        if (!isset($fromStorageRelease[$cycleData['from_area'] . '-' . $cycleData['from_containerId']])) {
                            $fromStorageRelease[$cycleData['from_area'] . '-' . $cycleData['from_containerId']] = $cycleData;
                        }
                        if (isset($fromStorageRelease[$cycleData['to_area'] . '-' . $cycleData['to_containerId']])) {
                            unset($fromStorageRelease[$cycleData['to_area'] . '-' . $cycleData['to_containerId']]);
                        }
                        $transferData[] = $cycleData;
                        unset($fromData[$cycleData['from_area'] . '-' . $cycleData['from_containerId']]);
                    }
                    //var_dump('------$cycleTransferData====>' . var_export($cycleTransferData, true));
                    $this->info('行号：' . $line . '，转入(新)储位：' . $toContainerArea . '-' . $toContainerId . ' 的后续储位读取完成');
                    $cycleTransferData = [];
                } else {
                    if (!empty($cycleTransferData)) {
                        foreach ($cycleTransferData as $cycleData) {
                            $this->error('行号：' . $cycleData['line'] . '，转入(新)储位：' . $cycleData['to_area'] . '-' . $cycleData['to_containerId'] . ' 的后续储位已被其它产品占用，无法继续转移');
                        }
                    }
                    $cycleTransferData = [];
                    $this->error('行号：' . $line . '，转入(新)储位：' . $toContainerArea . '-' . $toContainerId . ' 已被其它产品占用');
                    continue;
                }
            }
            $commodity = $fromStorage->commodity;
            /** @phpstan-ignore-next-line */
            if (!$commodity) {
                $this->error('行号：' . $line . '，转出(旧)储位：' . $fromContainerArea . '-' . $fromContainerId . ' 的产品' . $fromStorage->commodity_id . '不存在');
                continue;
            }
            $tmpData = [
                'warehouse_id' => $tmpWarehouseId,
                'commodity_id' => $commodity->id,
                'barcode' => $commodity->barCode,
                'count' => $fromStorage->storageCommodity()->sum('mounted_count'),
                'from_area' => $fromContainerArea,
                'from_containerId' => $fromContainerId,
                'to_area' => $toContainerArea,
                'to_containerId' => $toContainerId,
                'order_area' => '',
            ];
            $transferDataCheck = [];
            foreach ($transferData as $tranInfo) {
                $key = $tranInfo['from_area'] . '-' . $tranInfo['from_containerId'] . '-' . $tranInfo['to_area'] . '-' . $tranInfo['to_containerId'];
                $transferDataCheck[$key] = $tranInfo;
            }
            if (!isset($transferDataCheck[$fromContainerArea . '-' . $fromContainerId . '-' . $toContainerArea . '-' . $toContainerId])) {
                $transferData[] = $tmpData;
            }
            if (!isset($fromStorageRelease[$fromContainerArea . '-' . $fromContainerId])) {
                $fromStorageRelease[$fromContainerArea . '-' . $fromContainerId] = $tmpData;
            }
            if (isset($fromStorageRelease[$toContainerArea . '-' . $toContainerId])) {
                unset($fromStorageRelease[$toContainerArea . '-' . $toContainerId]);
            }
            unset($fromData[$fromContainerArea . '-' . $fromContainerId]);
        }

        //输出 格式：1 ，8100100019，1，stack，1002，stack，1003，""
        //仓库,产品条码,转移数量,转出储位区域,转出储位编号,转入储位区域,转入储位编号,产品发货区域（跨区转移变更发货区域需填写）
        if (!empty($transferData)) {
            $this->line("仓库,产品条码,转移数量,转出储位区域,转出储位编号,转入储位区域,转入储位编号,产品发货区域（跨区转移变更发货区域需填写）");
        }
        foreach ($transferData as $item) {
            $this->line("{$item['warehouse_id']},{$item['barcode']},{$item['count']},{$item['from_area']},{$item['from_containerId']},{$item['to_area']},{$item['to_containerId']},{$item['order_area']}");
        }
        return $transferData;
    }

    /**
     *  规则5:处理格式：库位,所在层,储位号码,条码 成 transferStart 方法可识别的格式。方便来库存转移 (会对比表格数据和实际储位数据差异来生成转移数据)
     * @param $data
     * @return array
     */
    public function rule5($data)
    {
        $warehouseId = 2; //默认为 CA1 仓库
        $toArea = 'stack'; //转入默认都为密集区
        $datas = collect();
        $allDatas = [];
        foreach ($data as $k => $item) {
            $line = $k + 1;
            if (count($item) < 4) {
                $this->error('行号：' . $line . '，格式错误');
                continue;
            }
            $containerId = intval(trim(str_replace([$toArea . '-'], '', $item[2]))); // 装入的储位
            $barCode = trim($item[3]); // 产品条码
            $commodity = Commodity::query()->where([
                'barCode' => $barCode,
            ])->first();
            if (!$commodity) {
                $this->error('条码:' . $barCode . '， 产品不存在，跳过！');
                continue;
            }
            //检查转入储位是否被占用
            $toStorage = WarehouseStorage::query()->where([
                'warehouse_id' => $warehouseId,
                'container_id' => $containerId,
                'storage_area' => $toArea,
            ])->first();
            if (!$toStorage) {
                $this->error('条码:' . $barCode . '，转入储位：' . $containerId . '，不存在，跳过！');
                continue;
            }
            $tmp = collect([
                'barcode' => $barCode,
                'container_id' => $containerId,
                'storage' => $toStorage,
                'line' => $line,
            ]);
            if (is_null($toStorage->commodity_id) || $toStorage->commodity_id == $commodity->id) {
                $datas->push($tmp);
            }
            $storageKey = $toArea . '_' . $containerId;
            $allDatas[$barCode][$storageKey] = [
                'barcode' => $barCode,
                'container_id' => $containerId,
                'storage' => $toStorage,
                'line' => $line,
            ];
        }
        $needData = $commodityModels = [];
        $barCodeData = $datas->pluck('barcode')->filter()->unique()->values();
        $barCodeGroupData = $datas->groupBy('barcode');
        foreach ($barCodeData as $barCode) {
            $commodity = Commodity::query()->where([
                'barCode' => $barCode,
            ])->first();
            if (!$commodity) {
                $this->error('条码:' . $barCode . '， 产品不存在，跳过！');
                continue;
            }
            $commodityModels[$barCode] = $commodity;
            if (!isset($barCodeGroupData[$barCode])) {
                $this->error('条码:' . $barCode . '， 没有需要转移的数据，跳过！');
                continue;
            }
            $toData = $barCodeGroupData[$barCode];
            //获取此产品已有储位
            $containers = WarehouseStorageCommodityBacklog::getContainers(
                $commodity->id,
                $warehouseId,
                WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER
            );
            $fromBackLogStorage = [];
            $fromContainers = collect();
            foreach ($containers as $container) {
                $storageKey = $container->storage_area . '_' . $container->container_id;
                if (!isset($allDatas[$barCode][$storageKey])) {
                    $fromContainers->push($container);
                }
                if ($container->backlogs()->sum('count') > 0) {
                    $sKey = $container->storage_area . '-' . $container->container_id;
                    $fromBackLogStorage[$sKey] = $container;
                }
            }
            if ($fromContainers->isEmpty()) {
                $this->error('条码:' . $barCode . '， 没有可转移的储位，跳过！');
                continue;
            }
            $fromContainersCount = count($fromContainers);
            $toContainersCount = $toData->count();
            if ($fromContainersCount >= $toContainersCount) {
                //一对一储位转移
                foreach ($fromContainers as $k => $item) {
                    $toContainerItem = $toData[$k] ?? $toData->last();
                    $needData[$barCode][] = [
                        'warehouse_id' => $warehouseId,                                 //仓库id
                        'commodity_id' => $commodity->id,                               //产品id
                        'container_id' => $toContainerItem['container_id'],             //转入的储位
                        'storage_area' => $toArea,                                      //转入区域
                        'storage' => $toContainerItem['storage'],                       //转入的储位
                        'count' => $item->total_mounted_count,                          //转移数量
                        'from_container' => $item,
                        'line' => $toContainerItem['line'],                             //行号
                    ];
                }
            } else {
                $commodityMountedCount = 0;
                foreach ($fromContainers as $container) {
                    $commodityMountedCount += $container->total_mounted_count;
                }
                if (!empty($fromBackLogStorage)) {
                    //存在下架方案，只能一对一转移
                    foreach ($fromContainers as $k => $item) {
                        $toContainerItem = $toData[$k] ?? $toData->last();
                        $needData[$barCode][] = [
                            'warehouse_id' => $warehouseId,                                 //仓库id
                            'commodity_id' => $commodity->id,                               //产品id
                            'container_id' => $toContainerItem['container_id'],             //转入的储位
                            'storage_area' => $toArea,                                      //转入区域
                            'storage' => $toContainerItem['storage'],                       //转入的储位
                            'count' => $item->total_mounted_count,                          //转移数量
                            'from_container' => $item,
                            'line' => $toContainerItem['line'],                             //行号
                        ];
                    }
                } else {
                    //平均数
                    $nextFromContainersCount = 0;
                    $nextFromContainersKey = 0;
                    $avgCount = floor($commodityMountedCount / $toContainersCount);
                    foreach ($toData as $k => $toItem) {
                        if ($nextFromContainersCount <= 0) {
                            $nextFromContainersCount = $fromContainers[$nextFromContainersKey]->total_mounted_count;
                        }
                        $count = min($avgCount, $nextFromContainersCount);
                        if (($k + 1) == $toContainersCount) {
                            $count = $nextFromContainersCount;
                        }
                        if ($count <= 0) {
                            continue;
                        }
                        $needData[$barCode][] = [
                            'warehouse_id' => $warehouseId,                         //仓库id
                            'commodity_id' => $commodity->id,                       //产品id
                            'container_id' => $toItem['container_id'],              //转入的储位
                            'storage_area' => $toArea,                              //转入区域
                            'storage' => $toItem['storage'],                        //转入的储位
                            'count' => $count,                                      //转移数量
                            'from_container' => $fromContainers[$nextFromContainersKey],
                            'line' => $toItem['line'],                              //行号
                        ];
                        $nextFromContainersCount -= $avgCount;
                        if ($nextFromContainersCount <= 0) {
                            $nextFromContainersKey++;
                        }
                    }
                }
            }
        }

        $transferData = [];
        //按先进先出的顺序对储位来匹配转出库存
        foreach ($needData as $barCode => $items) {
            $commodity = $commodityModels[$barCode];
            foreach ($items as $needItem) {
                $need = $needItem['count'];
                $transferData[] = [
                    'warehouse_id' => $warehouseId,
                    'barcode' => $barCode,
                    'commodity_id' => $commodity->id,
                    'count' => $need,
                    'from_area' => $needItem['from_container']->storage_area,
                    'from_containerId' => $needItem['from_container']->container_id,
                    'to_area' => $needItem['storage_area'],
                    'to_containerId' => $needItem['container_id'],
                    'order_area' => '',
                ];
            }
        }

        //输出 格式：1 ，8100100019，1，stack，1002，stack，1003，""
        //仓库,产品条码,转移数量,转出储位区域,转出储位编号,转入储位区域,转入储位编号,产品发货区域（跨区转移变更发货区域需填写）
        if (!empty($transferData)) {
            $this->line("仓库,产品条码,转移数量,转出储位区域,转出储位编号,转入储位区域,转入储位编号,产品发货区域（跨区转移变更发货区域需填写）");
        }
        foreach ($transferData as $item) {
            $this->line("{$item['warehouse_id']},{$item['barcode']},{$item['count']},{$item['from_area']},{$item['from_containerId']},{$item['to_area']},{$item['to_containerId']},{$item['order_area']}");
        }
        return $transferData;
    }

    /**
     * /**
     *  规则4:处理格式：库位,所在层,储位号码,条码 成 transferStart 方法可识别的格式。方便来库存转移
     * @param $data
     * @return array
     */
    public function rule4($data)
    {
        $warehouseId = 2; //默认为 CA1 仓库
        $toArea = 'stack'; //转入默认都为密集区
        $datas = collect();
        foreach ($data as $k => $item) {
            $line = $k + 1;
            if (count($item) < 4) {
                $this->error('行号：' . $line . '，格式错误');
                continue;
            }
            $containerId = intval(trim(str_replace([$toArea . '-'], '', $item[2]))); // 装入的储位
            $barCode = trim($item[3]); // 产品条码
            //检查转入储位是否被占用
            $toStorage = WarehouseStorage::query()->where([
                'warehouse_id' => $warehouseId,
                'container_id' => $containerId,
                'storage_area' => $toArea,
            ])->first();
            if (!$toStorage) {
                $this->error('条码:' . $barCode . '，转入储位：' . $containerId . '，不存在，跳过！');
                continue;
            }
            $tmp = collect([
                'barcode' => $barCode,
                'container_id' => $containerId,
                'storage' => $toStorage,
                'line' => $line,
            ]);

            $datas->push($tmp);
        }

        $needData = $commodityModels = [];
        $barCodeData = $datas->pluck('barcode')->filter()->unique()->values();
        $barCodeGroupData = $datas->groupBy('barcode');
        foreach ($barCodeData as $barCode) {
            $commodity = Commodity::query()->where([
                'barCode' => $barCode,
            ])->first();
            if (!$commodity) {
                $this->error('条码:' . $barCode . '， 产品不存在，跳过！');
                continue;
            }
            $commodityModels[$barCode] = $commodity;
            if (!isset($barCodeGroupData[$barCode])) {
                $this->error('条码:' . $barCode . '， 没有需要转移的数据，跳过！');
                continue;
            }
            $toData = $barCodeGroupData[$barCode];
            //获取此产品已有储位
            $containers = WarehouseStorageCommodityBacklog::getContainers(
                $commodity->id,
                $warehouseId,
                WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER
            );
            $fromContainersCount = count($containers);
            $toContainersCount = $toData->count();
            if ($fromContainersCount == $toContainersCount) {
                //一对一储位转移
                foreach ($containers as $k => $item) {
                    $toContainerItem = $toData[$k];
                    $needData[$barCode][] = [
                        'warehouse_id' => $warehouseId,                                 //仓库id
                        'commodity_id' => $commodity->id,                               //产品id
                        'container_id' => $toContainerItem['container_id'],             //转入的储位
                        'storage_area' => $toArea,                                      //转入区域
                        'storage' => $toContainerItem['storage'],                       //转入的储位
                        'count' => $item->total_mounted_count,                          //转移数量
                        'line' => $toContainerItem['line'],                             //行号
                    ];
                }
            } else {
                //其它情况，按平均分来把当前库存转入到储位里
                $commodityMountedCount = $commodity->warehouseMountedCountRealTime($warehouseId);
                //平均数
                $avgCount = floor($commodityMountedCount / $toContainersCount);
                foreach ($toData as $k => $toItem) {
                    //剩余部份全部转入最后一个储位里
                    if (($k + 1) == $toContainersCount) {
                        $avgCount = $commodityMountedCount;
                    } else {
                        $commodityMountedCount = $commodityMountedCount - $avgCount;
                    }
                    $needData[$barCode][] = [
                        'warehouse_id' => $warehouseId,                         //仓库id
                        'commodity_id' => $commodity->id,                       //产品id
                        'container_id' => $toItem['container_id'],              //转入的储位
                        'storage_area' => $toArea,                              //转入区域
                        'storage' => $toItem['storage'],                        //转入的储位
                        'count' => $avgCount,                                   //转移数量
                        'line' => $toItem['line'],                              //行号
                    ];
                }
            }
        }

        //检查转出的总库存是否满足，剩余库存不足够时，则剩余有多少，就全部转移过去
        foreach ($needData as $barCode => $items) {
            $commodity = $commodityModels[$barCode] ?? null;
            if (!$commodity) {
                $this->error('条码:' . trim($barCode) . '不存在');
                continue;
            }
            $commodityMountedCount = $commodity->warehouseMountedCountRealTime($warehouseId);
            $oldCommodityMountedCount = $commodityMountedCount;
            $realMountedCount = 0;
            foreach ($items as $itemKey => $item) {
                $lastMountedCount = $commodityMountedCount;
                $commodityMountedCount -= $item['count'];
                if ($commodityMountedCount < 0) {
                    if ($realMountedCount > 0) {
                        //剩余库存不足够时，则剩余有多少，就全部转移过去
                        if ($lastMountedCount > 0) {
                            $needData[$barCode][$itemKey]['count'] = $lastMountedCount;
                            $this->error('条码:' . trim($barCode) . '，行号：' . $item['line'] . '，剩余转出数量已经不足，剩余可转出数量为：'
                                . $lastMountedCount . '，需要转出数量为：' . $item['count']);
                        } else {
                            $this->error('条码:' . trim($barCode) . '，行号：' . $item['line'] . '，剩余可转出数量为：'
                                . $commodityMountedCount . '，不能处理转移，需要转出数量为：' . $item['count']);
                            unset($needData[$barCode][$itemKey]);
                        }

                    } else {
                        //第一次不满足，则把全部库存转移
                        if ($oldCommodityMountedCount <= 0) {
                            $this->error('条码:' . trim($barCode) . '，行号：' . $item['line'] . '，剩余可转出数量为：'
                                . $oldCommodityMountedCount . '，不能处理转移，需要转出数量为：' . $item['count']);
                            unset($needData[$barCode][$itemKey]);
                        } else {
                            $needData[$barCode][$itemKey]['count'] = $oldCommodityMountedCount;
                            $this->error('条码:' . trim($barCode) . '，行号：' . $item['line'] . '，转出数量已经不足，可转出数量为：' .
                                $oldCommodityMountedCount . '，需要转出数量为：' . $item['count']);
                        }
                    }
                } else {
                    $realMountedCount += $item['count'];
                }
            }
        }

        $transferData = [];
        //按先进先出的顺序对储位来匹配转出库存
        foreach ($needData as $barCode => $items) {
            $commodity = $commodityModels[$barCode];
            //获取此产品已有储位
            $containers = WarehouseStorageCommodityBacklog::getContainers(
                $commodity->id,
                $warehouseId,
                WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER
            );
            //获取此产品所有储位的可用库存
            $containersAll = [];
            foreach ($containers as $containerVal) {
                //获取此储位可用库存
                $storageCount = $containerVal->countFree();
                $containersAll[] = [
                    'container' => $containerVal,
                    'count' => $storageCount,
                ];
            }
            foreach ($items as $needItem) {
                $need = $needItem['count'];
                foreach ($containersAll as &$container) {
                    if ($need <= 0) {
                        break;
                    }
                    if ($container['count'] <= 0) {
                        continue;
                    }

                    // 当前储位可用库存数量
                    $canUse = min($need, $container['count']);

                    $transferData[] = [
                        'warehouse_id' => $warehouseId,
                        'barcode' => $barCode,
                        'commodity_id' => $commodity->id,
                        'count' => $canUse,
                        'from_area' => $container['container']->storage_area,
                        'from_containerId' => $container['container']->container_id,
                        'to_area' => $needItem['storage_area'],
                        'to_containerId' => $needItem['container_id'],
                        'order_area' => '',
                    ];

                    //扣减数量
                    $container['count'] -= $canUse;
                    $need -= $canUse;
                }
            }
        }

        //输出 格式：1 ，8100100019，1，stack，1002，stack，1003，""
        //仓库,产品条码,转移数量,转出储位区域,转出储位编号,转入储位区域,转入储位编号,产品发货区域（跨区转移变更发货区域需填写）
        if (!empty($transferData)) {
            $this->line("仓库,产品条码,转移数量,转出储位区域,转出储位编号,转入储位区域,转入储位编号,产品发货区域（跨区转移变更发货区域需填写）");
        }
        foreach ($transferData as $item) {
            $this->line("{$item['warehouse_id']},{$item['barcode']},{$item['count']},{$item['from_area']},{$item['from_containerId']},{$item['to_area']},{$item['to_containerId']},{$item['order_area']}");
        }
        return $transferData;
    }


    /**
     * @param $data
     * @param $transferAllMountCount 是否转移储位所有库存数量（true：转移储位所有库存数量，false：转移指定数量）
     * @return bool
     */
    public function transferStart($data, $transferAllMountCount = false)
    {
        $isCheckBackLogWhenTransfer = false;
        $result = true;
        // 数据格式：仓库,产品条码,转移数量,转出储位区域,转出储位编号,转入储位区域,转入储位编号,产品发货区域（跨区转移变更发货区域需填写）
        // 同区转移不需要填写转移数量，可为空。也不需要填写产品发货区域，为空
        // 跨区转移需要填写转移数量，和产品发货区域
        // 1 ，8100100019，1，stack，1002，stack，1003，""
        // 1 ，8100100020，10，rack，1002，stack，1003，rack
        foreach ($data as $item) {
            $isCheckBackLogWhenTransfer = false;
            $barCode = $item[1];
            $warehouseId = $item[0];
            $count = $item[2];
            $fromArea = $item[3];
            $fromContainerId = $item[4];
            $toArea = $item[5];
            $toContainerId = $item[6];
            $orderArea = $item[7];

            // 首先校验条码能不能找到商品
            $commodity = Commodity::query()->where([
                'barCode' => $barCode,
            ])->first();
            if (!$commodity) {
                $this->error('条码为' . trim($barCode) . '的商品不存在');
                $result = false;
                continue;
            }
            //检查对应储位库存是否足够
            $fromContainer = WarehouseStorage::query()->where([
                'storage_area' => $fromArea,
                'warehouse_id' => $warehouseId,
                'container_id' => $fromContainerId,
                'commodity_id' => $commodity->id,
            ])->first();
            if (!$fromContainer) {
                $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转出储位：" . $fromArea . '-' . $fromContainerId . '不存在，请检查');
                $result = false;
                continue;
            }
            if ($transferAllMountCount) {
                //转移储位所有库存
                $count = $fromContainer->storageCommodity()->sum('mounted_count');
                $isCheckBackLogWhenTransfer = true;
            } else {
                $mountedCount = $fromContainer->storageCommodity()->sum('mounted_count');
                if ($mountedCount < $count) {
                    $realCount = $fromContainer->storageCommodity()->sum('mounted_count');
                    $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转出储位：" . $fromArea . '-' . $fromContainerId . '剩余库存不足' . $count . '(' . $realCount . ')' . '，请检查');
                    $result = false;
                    continue;
                } else if ($mountedCount == $count) {
                    $isCheckBackLogWhenTransfer = true;
                }
            }

            //检查目标储位是否为空
            $toContainer = WarehouseStorage::query()->where([
                'storage_area' => $toArea,
                'warehouse_id' => $warehouseId,
                'container_id' => $toContainerId,
            ])->first();
            if ($toContainer) {
                if ($toContainer->commodity_id && $toContainer->commodity_id != $commodity->id) {
                    $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转入储位：" . $toArea . '-' . $toContainerId . '其它产品已占据，请检查');
                    $result = false;
                    continue;
                }

                //修改储位最大容量，防止第二迁移时储位容量不够（如果储位已经被此产品占用）
                if ($toContainer->commodity_id == $commodity->id) {
                    $currentMountedCount = $toContainer->getTotalMountedCountAttribute();
                    // 如果当前容量+转移数量大于最大容量，那么修改最大容量
                    if ((intval($currentMountedCount) + intval($count)) > intval($toContainer->maxcount)) {
                        $maxCount = $currentMountedCount + $count;
                        $toContainer->update([
                            'maxcount' => $maxCount,
                            'is_full' => $currentMountedCount >= $maxCount
                        ]);

                        // 如果储位被占据，那么修改最大容量后，需要看这个商品是否有某些订单可以由 【超过储位最大容量】变为【等待补货】
                        if ($toContainer->commodity != null) {
                            BusinessEventsInventory::availableIncreaseEvent(
                                $toContainer->commodity->user_id,
                                $toContainer->warehouse_id,
                                $toContainer->commodity->id,
                                0
                            );
                        }
                    }
                }
            }

            $sourceType = WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER;
            if ($fromArea != $toArea) {
                $sourceType = WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER;
                if (!$orderArea) {
                    $area = CommodityWarehouse::query()->where([
                        'commodity_id' => $commodity->id,
                        'warehouse_id' => $warehouseId,
                    ])->first();
                    //如果没有传入发货区域，则默认为该商品当前发货区域
                    $orderArea = $area ? $area->storage_area : '';
                }
            } else {
                //同区部份转移库存（走跨区转移才转移部份库存。同区现在只支持储位的全部库存转移）
                $fromMountedCount = $fromContainer->getTotalMountedCountAttribute();
                if (($fromMountedCount - $count) > 0) {
                    $sourceType = WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER;
                    if (!$orderArea) {
                        $area = CommodityWarehouse::query()->where([
                            'commodity_id' => $commodity->id,
                            'warehouse_id' => $warehouseId,
                        ])->first();
                        //如果没有传入发货区域，则默认为该商品当前发货区域
                        $orderArea = $area ? $area->storage_area : '';
                    }
                }
            }

            /**
             * @var WarehouseStorageTask|null $taskInfo
             */
            $taskInfo = null;
            try {
                $taskInfo = $this->createCommodityTransfer($commodity, $warehouseId, $fromArea, $fromContainerId, $sourceType, $count, $isCheckBackLogWhenTransfer);
                $this->finishTransfer($taskInfo, $toArea, $toContainerId, $orderArea, $isCheckBackLogWhenTransfer);
                $this->info("条码：" . $barCode . " warehouseId：" . $warehouseId . " 转出储位：" . $fromArea . '-' . $fromContainerId . " 转入储位：" . $toArea . '-' . $toContainerId . " 数量：" . $count . " 转移成功");
            } catch (\Throwable $e) {
                $this->error("条码为 {$barCode} 的商品转移出错：" . $e->getMessage());
                if ($taskInfo && $taskInfo->id) {
                    //取消task任务
                    //$this->info('取消task任务');
                    $taskInfo->refresh();
                    $taskInfo->runEvent('cancel');
                }
                $result = false;
                continue;
            }
        }
        return $result;
    }

    /**
     * @param WarehouseStorageTask $task
     * @param $storageArea
     * @param $containerId
     * @param $orderArea
     * @return void
     * @throws LogicException
     */
    private function finishTransfer(WarehouseStorageTask $task, $storageArea, $containerId, $orderArea, $isCheckBackLogWhenTransfer = false)
    {
        $storageClass = WarehouseStorage::class;
        /** @var WarehouseStorage|null $targetContainer */
        $targetContainer = $storageClass::query()
            ->where([
                'container_id' => $containerId,
                'storage_area' => $storageArea,
                'warehouse_id' => $task->warehouse_id
            ])->first(); //目标储位

        if (!$targetContainer) {
            throw new LogicException(Helper::trans('commodity-transfer.finish-transfer.storage-not-exist', [
                'storageArea' => $storageArea,
                'containerId' => $containerId
            ]));
        }
        // 大宗的原有历史储位，不允许转入
        if ($targetContainer->allow_type == WarehouseStorage::ALLOW_TYPE_OUTBOUND) {
            throw new LogicException(Helper::trans('commodity-transfer.finish-transfer.history-storage-not-allowed', [
                'storageArea' => $storageArea,
                'containerId' => $containerId
            ]));
        }
        $task = WarehouseStorageTask::find($task->id);
        //上锁
        $lock = Commodity::banByCommodityId($task->commodity_id, 'finishCommodityTransfer');
        try {
            $backlogs = null;
            /** @var WarehouseStorage $fromContainer */
            $fromContainer = WarehouseStorage::query()
                ->find($task->log->meta['from_container_id']);
            if ($fromContainer->backlogs()->sum('count') > 0 && $isCheckBackLogWhenTransfer) {
                //有下架方案。获取此储位的下架方案数据
                $backlogs = WarehouseStorageCommodityBacklog::where([
                    'commodity_id' => $fromContainer->commodity_id,
                    'warehouse_id' => $fromContainer->warehouse_id,
                    'warehouses_storages_id' => $fromContainer->id,
                    'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
                ])->whereIn('source', [WarehouseStorageCommodityBacklog::SOURCE_ORDER, WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD])
                    ->orderBy("put_on_at", "asc")->get();
            }
            $task->finishCommodityTransfer($targetContainer, $orderArea, $backlogs);
        } catch (\Throwable $e) {
            throw $e;
        } finally {
            //释放锁
            Commodity::releaseLock($lock, $task->commodity_id, 'finishCommodityTransfer');
        }
    }

    /**
     * @param Commodity $commodity
     * @param $warehouseId
     * @param $storageArea
     * @param $containerId
     * @param $sourceType
     * @param $count
     * @return WarehouseStorageTask|array
     * @throws LogicException
     * @throws \App\Exceptions\InventoryException
     */
    private function createCommodityTransfer(Commodity $commodity, $warehouseId, $storageArea, $containerId, $sourceType, $count, $isCheckBackLogWhenTransfer = false)
    {
        /** @var WarehouseStorage $storageClass */
        $storageClass = WarehouseStorage::class;
        $crossSourceType = [WarehouseStorageTask::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER, WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER];
        $transferSourceType = [WarehouseStorageTask::SOURCE_BULK_COMMODITY_TRANSFER, WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER];
        if (in_array($sourceType, $crossSourceType) && !$count) {
            throw new LogicException(Helper::trans('commodity-transfer.create-commodity-transfer.cross-area-count-required'));
        }

        auth('admin')->login(AdminUser::oldest()->first()); // 因为需要读取管理员的 id , 所以这里登录一个管理员

        /** @var Commodity $commodityClass */
        $commodityClass = Commodity::class;
        $commodityId = $commodity->id;
        $lock = $commodityClass::banByCommodityId($commodityId, 'createCommodityTransfer');

        $fromContainer = $storageClass::where([
            'storage_area' => $storageArea,
            'warehouse_id' => $warehouseId,
            'container_id' => $containerId,
        ])->first();

        $commodity = $commodityClass::find($commodityId);

        if (!$isCheckBackLogWhenTransfer) {
            // 如果该储位有其他未完成的下架任务，不能发起转移
            if ($fromContainer->backlogs()->sum('count') > 0) {
                $commodityClass::releaseLock($lock, $commodityId, 'createCommodityTransferNeedRefresh');
                throw new LogicException(Helper::trans("exceptions.common.message", ['message' => $fromContainer->backlogTypeAndCountToMsg($commodity->barCode)]));
            }
        }

        if ($fromContainer->commodity_id != $commodityId) {
            /** @var Commodity $commodity */

            $commodityClass::releaseLock($lock, $commodityId, 'createCommodityTransferNeedRefresh');
            throw new LogicException(Helper::trans('commodity-transfer.create-commodity-transfer.source-storage-not-occupied', [
                'containerId' => $fromContainer->container_id,
                'barCode' => $commodity->barCode
            ]));
        }

        //推荐的储位，如果是跨区域转移，需要推荐另一个区域的
        $recommendArea = in_array($sourceType, $transferSourceType) ? $storageArea : ($storageArea == Warehouse::AREA_RACK ? Warehouse::AREA_STACK : Warehouse::AREA_RACK);
        // 先查看有无已有任务：
        $task = WarehouseStorageTask::where([
            'commodity_id' => $commodityId,
        ])->whereIn('source_type', array_merge($transferSourceType, $crossSourceType))
            ->whereIn('status', [WarehouseStorageTask::STATUS_STARTING, WarehouseStorageTask::STATUS_DRAFT])
            ->first();

        // 如果已有任务，但和当前类型不一样，提示先完成之前的任务；
        if ($task && $task->source_type != $sourceType) {
            $commodityClass::releaseLock($lock, $commodityId, 'createCommodityTransferNeedFinishBefore');
            throw new LogicException(Helper::trans('commodity-transfer.create-commodity-transfer.existing-task', [
                'barCode' => $task->commodity->barCode,
                'taskType' => WarehouseStorageCommodityBacklog::sourceToName($task->source_type)
            ]));
        }

        // 跨区域转移，需要先完成前一个转移任务
        if (
            $task && in_array($sourceType, $crossSourceType) &&
            $task->log->meta['from_container_id'] != $fromContainer->id
        ) {
            $commodityClass::releaseLock($lock, $commodityId, 'createCommodityTransferNeedFinishBefore');
            throw new LogicException(Helper::trans('commodity-transfer.create-commodity-transfer.pending-task', [
                'barCode' => $task->commodity->barCode
            ]));
        }

        try {
            if (!$task) {
                $recommendContainers = $storageClass::getCommodityTransferContainer($commodityId, $warehouseId, $recommendArea, $fromContainer, $sourceType);
                $task = WarehouseStorageTask::commodityTransferGenerate($commodityId, $warehouseId, $recommendContainers, $fromContainer, $sourceType, $count, $isCheckBackLogWhenTransfer);
                $task['exist'] = false;
            } else {
                // 应该要重新推荐储位， 因为之前推荐过的储位可能已经失效了
                $recommendContainers = $storageClass::getCommodityTransferContainer($commodityId, $warehouseId, $recommendArea, $fromContainer, $sourceType);
                // 也许是转另一个储位，这里要更新
                $task->log->update([
                    'meta' => [
                        'from_container_id' => $fromContainer->id,
                    ],
                ]);

                $task->updateRecommendContainer($recommendContainers);
                $task['containers'] = $recommendContainers;
                $task['exist'] = true;
            }
            return $task;
        } catch (\Exception $e) {
            throw $e;
        } finally {
            // 释放锁
            $commodityClass::releaseLock($lock, $commodityId, 'createCommodityTransfer');
        }
    }
}
// @codingStandardsIgnoreEnd
