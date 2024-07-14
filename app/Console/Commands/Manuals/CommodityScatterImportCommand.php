<?php

namespace App\Console\Commands\Manuals;

use App\AdminUser;
use App\Commodity;
use App\Imports\CommodityScatterImport;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\Services\Inventory\Manager\ScatteredShelvesManager;
use App\Services\Inventory\StorageManager\ShelvesManager;
use App\WarehousesStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

/**
 * https://github.com/zipto/backend-app/issues/2077
 * 本脚本，接收一个 excel 链接，下载文件到本地，进行解析，来批量上架/下架小包产品
 * 模板以：https://github.com/zipto/backend-app/issues/2077#issue-2048268876 这个文件为准
 * 如果最新给的文件和模板的不一样，那么按照模板格式调整一下
 */
class CommodityScatterImportCommand extends Command
{
    protected $signature = 'commodity:scatter-import {--file=} {--save=}';

    protected $description = '小包零星上下架批量处理';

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
            Storage::put("commodity_scatter_import.xls", file_get_contents($file));
        } catch (\Exception $e) {
            $this->error('文件下载失败');
            return;
        }

        $sheets = Excel::toArray(new CommodityScatterImport(), storage_path('app/commodity_scatter_import.xls'));
        $data = $sheets[0];
        // 去掉第一行，因为第一行是表头
        array_shift($data);
        $this->line("共有" . count($data) . "条数据需要处理");

        if (!$this->check($data)) {
            $this->error('数据校验失败');
            // 删除文件
            Storage::delete("commodity_scatter_import.xls");
            return;
        }

        if ($save == '1') {
            $this->save($data);
        }
        Storage::delete("commodity_scatter_import.xls");
    }

    /**
     * @param $data
     * @return bool
     */
    public function check($data)
    {
        $result = true;
        // 数据格式：客户id  条码    sku 数量  储位  区域  类型 仓库
        foreach ($data as $item) {
            // 首先校验条码能不能找到商品
            $commodity = Commodity::where([
                'user_id' => trim($item[0]),
                'barCode' => trim($item[1]),
                'SKU' => trim($item[2]),
            ])->first();
            if (!$commodity) {
                $this->error('条码为' . trim($item[2]) . '的商品不存在');
                $result = false;
                continue;
            }

            // 如果是下架，那么看对应的储位 库存是否足够下架
            if ($item[6] == '下架') {
                // 先找到是否有储位
                $container = WarehousesStorage::where([
                    'commodity_id' => $commodity->id,
                    'warehouse_id' => $item[7],
                    'storage_area' => $item[5],
                    'container_id' => $item[4],
                ])->first();

                if (!$container) {
                    $this->error("条码为 {$item[2]} . '的商品当前并不占据在 {$item[4]} 储位");
                    $result = false;
                    continue;
                }
                // 看储位是否有足够库存供下架
                if ($container->countFree() < $item[3]) {
                    $this->error("条码为 {$item[2]} . '的商品当前储位 {$item[4]} 库存不足，当前库存为 {$container->countFree()}，需下架数量为 {$item[3]}");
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
            // 数据格式：客户id  条码    sku 数量  储位  区域  类型 仓库
            foreach ($data as $item) {
                $this->line("正在处理条码为" . trim($item[1]) . "的商品");
                $commodity = Commodity::where([
                    'user_id' => trim($item[0]),
                    'barCode' => trim($item[1]),
                    'SKU' => trim($item[2]),
                ])->first();
                $warehouseId = $item[7];
                $count = $item[3];
                if ($item[6] == '上架') {
                    /**
                     * @psalm-suppress UndefinedInterfaceMethod
                     */
                    auth('admin')->login(AdminUser::oldest()->first()); // 因为在 ShelvesManager 需要读取管理员的 id , 所以这里登录一个管理员
                    $manager = new ShelvesManager('commodity', $commodity->id, $warehouseId, $count, ShelvesManager::SOURCE_TYPE_WAREHOUSE_SCATTERED, $commodity->id);
                    $manager->userId = $commodity->user_id;
                    $shelvesStorageInfo = $manager->shelvesStorageInfo();
                    $shelvesStorageInfo[0]['count'] = $count;
                    $shelvesStorageInfo[0]['maxcount'] += $count;
                    WarehousesStorage::tryHoldJudge([$shelvesStorageInfo[0]], $warehouseId);
                    ScatteredShelvesManager::putAway([$shelvesStorageInfo[0]], $warehouseId);
                } elseif ($item[6] == '下架') {
                    $task = WarehouseStorageTask::generate(
                        $commodity->id,
                        $count,
                        $warehouseId,
                        $item[4],
                        WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY,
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
