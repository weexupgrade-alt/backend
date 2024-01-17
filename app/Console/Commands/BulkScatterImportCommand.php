<?php

namespace App\Console\Commands;

use App\BulkCommodity;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Helper;
use App\Imports\BulkScatterImport;
use App\Services\Inventory\Logger\BulkScatteredPutAwayLogBuilder;
use App\Services\Inventory\Logger\BulkWarehouseInventoryLogger;
use App\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

/**
 * https://github.com/zipto/backend-app/issues/1931
 * 本脚本，接收一个 excel 链接，下载文件到本地，进行解析，来批量上架/下架大宗产品
 * 模板以：https://github.com/zipto/backend-app/issues/1931#issuecomment-1823792062 这个文件为准
 * 如果最新给的文件和模板的不一样，那么按照模板格式调整一下
 */
class BulkScatterImportCommand extends Command
{
    protected $signature = 'bulk:scatter-import {--file=} {--save=}';

    protected $description = '大宗产品零星上下架批量处理';

    public function handle(): void
    {
        $file = $this->option('file');
        $save = $this->option('save');

        if (!$file) {
            $this->error('请指定文件路径');
            return;
        }

        try {
            /** @psalm-suppress InvalidScalarArgument */
            Storage::put("bulk_scatter_import.xls", file_get_contents($file));
        } catch (\Exception $e) {
            $this->error('文件下载失败');
            return;
        }

        $sheets = Excel::toArray(new BulkScatterImport(), storage_path('app/bulk_scatter_import.xls'));
        $data = $sheets[0];
        // 去掉第一行，因为第一行是表头
        array_shift($data);
        $this->line("共有" . count($data) . "条数据需要处理");

        if (!$this->check($data)) {
            $this->error('数据校验失败');
            // 删除文件
            Storage::delete("bulk_scatter_import.xls");
            return;
        }

        if ($save == '1') {
            $this->save($data);
        }
        Storage::delete("bulk_scatter_import.xls");
    }

    /**
     * @param $commodity
     * @param $warehouseId
     * 读取当前，所有符合条件的批次
     */
    public function batches($commodity, $warehouseId)
    {
        $batches = BulkStorageBoxItem::where([
            'commodity_id' => $commodity->id,
        ])->where('mounted_count', '>', 0)
            ->with(['box', 'box.container'])
            ->orderBy('put_on_at', 'desc')
            ->get()->filter(function ($item) use ($warehouseId) {
                if ($item->container()->warehouse_id != $warehouseId) {
                    return false;
                }
                //只能上下架到非转运头程 或 小转大来源 的储位 或者退仓储位
                return $item->container()->source == BulkWarehouseStorage::SOURCE_FROM_COMMODITY ||
                    (in_array($item->container()->type, [BulkWarehouseStorage::TYPE_BOX, BulkWarehouseStorage::TYPE_TRUCK])
                        && $item->container()->source == BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY) ||
                    $item->container()->source == BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY || $item->container()->source == BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY;
            });
        return $batches;
    }

    /**
     * @param $data
     * @return bool
     * 每一个元素的格式如下：
     * 24 => array:5 [
     * 0 => 82362
     * 1 => "NC1"
     * 2 => "133Q-CREAM"
     * 3 => "下架"
     * 4 => 1
     * ]
     */
    public function check($data)
    {
        $result = true;
        foreach ($data as $item) {
            // 首先校验条码能不能找到商品
            $bulkCommodity = BulkCommodity::where([
                'user_id' => $item[0],
                'barCode' => trim($item[2]),
            ])->first();
            if (!$bulkCommodity) {
                $this->error('条码为' . trim($item[2]) . '的商品不存在');
                $result = false;
                continue;
            }

            // 如果是下架，那么校验库存是否足够下架
            if ($item[3] == '下架') {
                $warehouse = Warehouse::where(['code' => $item[1]])->first();
                if (!$warehouse) {
                    $this->error('仓库编码为' . $item[1] . '的仓库不存在');
                    $result = false;
                    continue;
                }
                $batches = $this->batches($bulkCommodity, $warehouse->id);
                if ($item[4] == '清零') {
                    $item[4] = $batches->sum('mounted_count');
                    Helper::writeLog('bulk-scatter', "条码为" . trim($item[2]) . "的商品需要清零，将下架掉所有非转运库存，总数量为:" . $item[4]);
                }
                if ($batches->count() == 0 || $batches->sum('mounted_count') < $item[4]) {
                    $this->error('条码为' . trim($item[2]) . '的商品不足以下架，库存为' . $batches->sum('mounted_count') . "，需下架数量为{$item[4]}");
                    $result = false;
                    continue;
                }
            }
        }
        return $result;
    }

    public function save($data)
    {
        \DB::transaction(function () use ($data) {
            foreach ($data as $item) {
                $this->line("正在处理条码为" . trim($item[2]) . "的商品");
                $bulkCommodity = BulkCommodity::where([
                    'user_id' => $item[0],
                    'barCode' => trim($item[2]),
                ])->first();
                $warehouse = Warehouse::where(['code' => $item[1]])->first();

                $batches = $this->batches($bulkCommodity, $warehouse->id);

                if ($item[3] == '上架') {
                    // 如果当前没占据储位，那么就上架到新储位
                    if ($batches->count() == 0) {
                        BulkWarehouseStorage::scatterPutawayWithNewContainer($bulkCommodity->id, $warehouse->id, $item[4], [
                            'commodity_id' => $bulkCommodity->id,
                            'warehouse_id' => $warehouse->id,
                            'count' => $item[4],
                            'from' => 'special_admin_scatter_putaway',
                        ]);
                    } else {
                        $this->add($bulkCommodity->id, $batches->first()->box->container->id, $item[4]);
                    }
                } elseif ($item[3] == '下架') {
                    if ($item[4] == '清零') {
                        $item[4] = $batches->sum('mounted_count');
                        Helper::writeLog('bulk-scatter', "条码为" . trim($item[2]) . "的商品需要清零，将下架掉所有非转运库存，总数量为:" . $item[4]);
                    }
                    $this->deduce($bulkCommodity->id, $item[4], $warehouse->id);
                }
            }
        });
    }

    private function add($commodity_id, $container_id, $count)
    {
        \DB::transaction(function () use ($count, $container_id, $commodity_id) {
            $commodity = BulkCommodity::findOrFail($commodity_id);
            // 找到该储位的 所有box_items，按 put_on_at 倒序，因为要上架到最新的批次中
            $box_items = BulkStorageBoxItem::where(['commodity_id' => $commodity_id])
                ->with(['box', 'box.container'])
                ->where('mounted_count', '>', 0)
                ->orderBy('put_on_at', 'desc')->get()
                ->filter(function ($item) use ($container_id) {
                    return $item->container()->id == $container_id;
                });
            $container = $box_items->first()->container();
            $before_count = $commodity->warehouseMountedCountRealTime($container->warehouse_id);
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
        });
    }

    public function deduce($commodity_id, $count, $warehouse_id)
    {
        $bulkCommodity = BulkCommodity::findOrFail($commodity_id);
        $box_items = $this->batches($bulkCommodity, $warehouse_id);
        \DB::transaction(function () use ($warehouse_id, $commodity_id, $box_items, $count) {
            $commodity = BulkCommodity::findOrFail($commodity_id);

            $left_count = $count;
            foreach ($box_items as $box_item) { //按照先进先出原则，减去数量
                $before_count = $commodity->warehouseMountedCountRealTime($warehouse_id);
                if ($left_count == 0) {
                    break;
                }
                $container = $box_item->container();
                $deduceCount = $box_item->mounted_count > $left_count ? $left_count : $box_item->mounted_count; //这个批次减去的数量
                $left_count = $left_count - $deduceCount;
                $box_item->mounted_count -= $deduceCount;
                $box_item->save();
                if ($box_item->refresh()->box) {
                    $box_item->box->tryRelease();
                }
                if ($container->refresh()->storageBoxes()->count() == 0) {
                    $container->tryRelease();
                }
                $this->saveModelLog($commodity_id, $container->id, $before_count, 'deduce', $deduceCount);
                $log = "商品:{$commodity_id},从储位{$container->container_id},下架数量{$deduceCount}";
                Helper::writeLog('bulk-scatter', $log);
            }

            // 减少仓库统计总数
            $commodity->deduceWarehouseMountedCount($count, $warehouse_id);
        });
    }


    private function saveModelLog($commodity_id, $container_id, $before_count, $type, $count): void
    {
        /** @var BulkWarehouseStorage $container */
        $container = BulkWarehouseStorage::find($container_id);

        /** @var BulkCommodity $bulk_commodity */
        $bulk_commodity = BulkCommodity::find($commodity_id);
        $logger = new BulkWarehouseInventoryLogger();
        $logger->setMeta([]);
        $logger->setBulkCommodity($bulk_commodity);
        $logger->setBeforeQuantity($before_count);
        $type == 'add' && $logger->setAddQuantity($count);
        $type == 'deduce' && $logger->setDeduceQuantity($count);
        $logger->setContainerId((string)$container->id);
        $logger->setContainers($container->container_id);
        $logger->setWarehouseId($container->warehouse_id);
        $builder = new BulkScatteredPutAwayLogBuilder();
        $builder->setChangedLog($logger);
        $builder->saveLog();
    }
}
