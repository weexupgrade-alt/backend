<?php

namespace App\Console\Commands\Ones\Release\Acl;

use App\Commodity;
use App\Helper;
use App\Models\Acl\WarehouseCommodity;
use App\Models\Acl\WarehouseUser;
use App\WarehouseInventoryLog;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;

// @codingStandardsIgnoreStart
class InitWarehouseCommodityAndUserRelation extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'one:release:acl:init-warehouse-commodity-and-user-relation-20250519 {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '初始化「仓库-产品关联」数据，「仓库-客户关联」数据';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return void
     */
    public function handle()
    {
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        $save = (int)$this->option('save');
        if (1 == $save) {
            $this->handelMsg('保存数据');
        } else {
            $this->handelMsg('不保存数据');
        }

        // 查询产品总数
        $totalCommodities = Commodity::query()
            ->withTrashed()
            ->count();

        $this->handelMsg('总共有 ' . $totalCommodities . '条记录');

        // 初始化进度条
        $this->output->progressStart($totalCommodities);

        // 查询产品
        Commodity::query()
            ->withTrashed()
            ->chunkById(500, function ($commodities) use ($save) {
                foreach ($commodities as $commodity) {
                    // 查询产品出入库记录，按 warehouse_id 分组，确定产品出现在哪些仓库
                    $warehouseIds = WarehouseInventoryLog::query()
                        ->where('commodity_id', $commodity->id)
                        ->distinct('warehouse_id')
                        ->pluck('warehouse_id')
                        ->toArray();

                    // 遍历仓库，更新仓库-产品关联
                    foreach ($warehouseIds as $warehouseId) {
                        // 初始化仓库-产品关联
                        $warehouseCommodity = new WarehouseCommodity();
                        $warehouseCommodity->warehouse_id = $warehouseId;
                        $warehouseCommodity->commodity_id = $commodity->id;
                        $this->handelMsg('初始化仓库：' . $warehouseId . '的产品：' . $commodity->id);

                        if (1 == $save) {
                            $warehouseCommodity->save();
                        }

                        // 初始化仓库-客户关联，如果仓库已经关联过客户，则不再重复关联
                        $warehouseUser = WarehouseUser::query()
                            ->where('warehouse_id', $warehouseId)
                            ->where('user_id', $commodity->user_id)
                            ->first();

                        if (is_null($warehouseUser)) {
                            $warehouseUser = new WarehouseUser();
                            $warehouseUser->warehouse_id = $warehouseId;
                            $warehouseUser->user_id = $commodity->user_id;
                            $this->handelMsg('初始化仓库：' . $warehouseId . '的客户：' . $commodity->user_id);
                            if (1 == $save) {
                                $warehouseUser->save();
                            }
                        }
                    }

                    // 更新进度
                    $this->output->progressAdvance();
                }
            });

        // 完成进度条
        $this->output->progressFinish();
        $this->handelMsg('处理完成');
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('init-warehouse-commodity-and-user-relation-20250519', $msg);
    }
}
// @codingStandardsIgnoreEnd
