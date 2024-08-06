<?php

namespace App\Console\Commands;

use App\AdminUser;
use App\BulkCommodity;
use App\BulkStorageBoxItem;
use App\Helper;
use App\Imports\BulkScatterImport;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\Services\Inventory\Manager\BulkScatteredPutAwayManager;
use App\Services\Inventory\StorageManager\ShelvesManager;
use App\Warehouse;
use App\WarehousesStorage;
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
            ->get()
            ->filter(function ($item) use ($warehouseId) {
                if ($item->container->warehouse_id != $warehouseId) {
                    return false;
                }
                return !$item->container->is_transport; // 非转运储位才能下架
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

                $count = $item[4];
                if ($item[3] == '上架') { // 按照储位3.0的规则来上架
                    /** @psalm-suppress UndefinedInterfaceMethod  */
                    auth('admin')->login(AdminUser::oldest()->first()); // 因为在 ShelvesManager 需要读取管理员的 id , 所以这里登录一个管理员
                    $manager = new ShelvesManager(
                        'bulk_commodity',
                        $bulkCommodity->id,
                        $warehouse->id,
                        $count,
                        ShelvesManager::SOURCE_TYPE_WAREHOUSE_SCATTERED,
                        $bulkCommodity->id
                    );
                    // 获得推荐储位
                    $shelvesStorageInfo = $manager->shelvesStorageInfo();
                    $shelvesStorageInfo[0]['count'] = $count;
                    $shelvesStorageInfo[0]['maxcount'] += $count;
                    // 进行尝试占用的判断，查看这批上架是否符合规范
                    WarehousesStorage::tryHoldJudge([$shelvesStorageInfo[0]], $warehouse->id);
                    $res = BulkScatteredPutAwayManager::putAway([$shelvesStorageInfo[0]], $warehouse->id);
                } elseif ($item[3] == '下架') {
                    if ($count == '清零') {
                        $count = $batches->sum('mounted_count');
                        Helper::writeLog('bulk-scatter', "条码为" . trim($item[2]) . "的商品需要清零，将下架掉所有非转运库存，总数量为:" . $count);
                    }
                    $task = WarehouseStorageTask::generate(
                        $bulkCommodity->id,
                        $count,
                        $warehouse->id,
                        $bulkCommodity->id,
                        WarehouseStorageTask::SOURCE_BULK_SCATTERED_PUT_AWAY,
                        false,
                    );
                    WarehousesStorageCommoditiesBacklog::generate(
                        $task->commodity_id,
                        $task->warehouse_id,
                        $task->count,
                        $task->id,
                        $task->source_type
                    );
                    $task->status = WarehouseStorageTask::STATUS_STARTING;
                    $task->save();
                    $task->runEvent('finish');
                }
            }
        });
    }
}
