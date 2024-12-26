<?php

namespace App\Console\Commands\Manuals\Export;

use App\Commodity;
use App\Helper;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use Illuminate\Console\Command;

class NewExportCommodityStorage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:export:new-commodity-storage {--mergeBatch=true} ';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '导出产品所有库存';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    private function getHeader()
    {
        $line = [
            'WarehouseID',
            'UserID',
            'SKU',
            'Barcode',
            'StorageArea',
            'ContainerID',
            'MountedCount',
        ];

        return implode(',', $line);
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        ini_set('memory_limit', '8G');

        $this->logAndInfo('开始导出产品库存');
        $warehouseCode = null;
        $warehouseId = null;
        do {
            $warehouseCode = $this->ask("请输入仓库名称，all 代表所有", 'IL1');
            if (!$this->validWarehouseCode($warehouseCode)) {
                $this->error('仓库不存在，请重新输入');
            }
        } while (!$this->validWarehouseCode($warehouseCode));

        if ($warehouseCode != 'all') {
            $warehouseId = Warehouse::byCode($warehouseCode)->id;
            $this->logAndInfo('已选择仓库 ' . $warehouseCode . ' ( ID=' . $warehouseId . ' )');
        } else {
            $this->logAndInfo('已选择所有仓库');
        }

        $userState = null;
        do {
            $userState = $this->ask("请输入用户状态，active 表示启用，disabled 表示禁用，limited 表示受限，all 表示所有", 'all');
            if (!$this->validUserState($userState)) {
                $this->error('用户状态错误，请重新输入');
            }
        } while (!$this->validUserState($userState));

        $this->logAndInfo('已选择用户状态为 ' . $userState);


        $commodityState = null;
        do {
            $commodityState = $this->ask("请输入产品状态，enabled 表示启用，disabled 表示禁用，all 表示所有", 'enabled');
            if (!$this->validCommodityState($commodityState)) {
                $this->error('产品状态错误，请重新输入');
            }
        } while (!$this->validCommodityState($commodityState));

        $this->logAndInfo('已选择产品状态为 ' . $commodityState);

        $this->logAndInfo('开始查询符合条件的数据');

        $userQuery = User::query();
        if ($userState != 'all') {
            $userQuery->where('state', $userState);
        }
        $userCount = $userQuery->count();
        $this->logAndInfo('共查询到状态为 ' . $userState . ' 的用户 ' . $userCount . ' 个');

        $userIds = $userQuery->get()->pluck('id')->all();


        $commodityQuery = Commodity::query();
        if ($userState != 'all') {
            $commodityQuery->whereIn('user_id', $userIds);
        }
        if ($commodityState != 'all') {
            $commodityQuery->where('state', $commodityState);
        }

        $commodityCount = $commodityQuery->count();
        $this->logAndInfo('共查询到状态为 ' . $commodityState . ' 的产品' . $commodityCount . ' 个');

        if ($commodityCount == 0) {
            $this->error('没有符合条件的数据，请重新选择条件');
            return;
        }

        if (!$this->confirm('是否确认导出?', true)) {
            return;
        }

        $progressBar = $this->output->createProgressBar($commodityCount);
        $progressBar->start();

        $filePath = storage_path($this->getFileName($warehouseCode, $userState, $commodityState));

        file_put_contents($filePath, $this->getHeader() . PHP_EOL);

        foreach ($commodityQuery->cursor() as $commodity) {
            $containersQuery = WarehouseStorage::query();
            $containersQuery->where('commodity_id', $commodity->id);
            if ($warehouseCode != 'all') {
                $containersQuery->where('warehouse_id', $warehouseId);
            }

            foreach ($containersQuery->cursor() as $container) {
                if ($container->total_mounted_count > 0) {
                    file_put_contents($filePath, $this->formarContainertData($container, $commodity) . PHP_EOL, FILE_APPEND);
                }
            }

            $progressBar->advance();
        }
        $progressBar->finish();
        echo PHP_EOL;
        $this->logAndInfo('导出完成，文件路径为 ' . $filePath);

        if (!$this->confirm('是否上传文件到oss?', true)) {
            return;
        }

        $this->logAndInfo('开始上传文件');
        $key = 'export-of-csv/' . date('Y/m') . '/' . rand(1000, 9999) . '-' . $this->getFileName($warehouseCode, $userState, $commodityState);
        $result = Helper::uploadOss($filePath, $key, 'text/csv');
        $this->logAndInfo('上传成功');
        $url = Helper::ossUrl($result);
        $this->logAndInfo('oss地址：' . $url);
        unlink($filePath);
        $this->logAndInfo('本地文件已删除');
    }

    public function validWarehouseCode($warehouseCode)
    {
        if ($warehouseCode == 'all') {
            return true;
        }
        return Warehouse::byCode($warehouseCode) != null;
    }

    public function validUserState($userState)
    {
        return in_array($userState, ['all', 'disabled', 'active', 'limited']);
    }

    public function validCommodityState($commodityState)
    {
        return in_array($commodityState, ['all', 'disabled', 'enabled']);
    }

    public function logAndInfo($info)
    {
        Helper::writeLog('new-export-commodity-storage', $info);
        $this->line($info);
    }

    public function writeFile($line)
    {
        $this->logAndInfo($line);
    }

    public function formarContainertData($container, $commodity)
    {
        $data = [];
        $data[] = $container->warehouse_id;
        $data[] = $commodity->user_id;
        $data[] = $commodity->SKU;
        $data[] = $commodity->barCode;
        $data[] = $container->storage_area == 'rack' ? '流通区' : '密集区';
        $data[] = $container->join_container_id;
        $data[] = $container->total_mounted_count;
        $line = implode(',', $data);
        return $line;
    }

    public function getFileName($warehouseCode, $userState, $commodityState)
    {
        return 'commodity-storage-warehouse-' . $warehouseCode . '-user_state-' . $userState . '-commodity_state-' . $commodityState . '.csv';
    }
}
