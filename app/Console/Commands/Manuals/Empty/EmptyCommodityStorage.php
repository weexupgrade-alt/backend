<?php

namespace App\Console\Commands\Manuals\Empty;

use App\OutboundOrder;
use App\Providers\AppServiceProvider;
use Illuminate\Console\Command;
use App\Warehouse;
use App\Services\UserPanel\UserPanelService;

class EmptyCommodityStorage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:empty:commodity-storage {--save=0} {--disableuser}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '清空小包产品所有库存';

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
     * @return mixed
     */
    public function handle()
    {
        $userIds = [];
        $warehouseIds = [];

        try {
            $warehouseIds = $warehouseIds ?: Warehouse::columnList('id');

            // 废弃草稿和等待分拣状态的订单
            foreach ($warehouseIds as $warehouseId) {
                $orders = \App\OutboundOrder::query()
                    ->whereIn('state', [OutboundOrder::STATE_DRAFT, OutboundOrder::STATE_WAITING_FOR_SORT, OutboundOrder::STATE_SORTED, OutboundOrder::STATE_UNCHARGED])
                    ->where('warehouse_id', $warehouseId)
                    ->whereIn('user_id', $userIds)
                    ->get();
                foreach ($orders as $order) {
                    $this->line("Delete order: " . json_encode([
                            "id" => $order->id,
                            "orderId" => $order->orderId,
                            "user_id" => $order->user_id,
                            "state" => $order->state,
                            "warehouse_id" => $order->warehouse_id,
                        ]));
                    $order->delete();
                }
            }

            // 先检查sorting count，有不为0的就抛错
            foreach ($userIds as $userId) {
                foreach ($warehouseIds as $warehouseId) {
                    $commodities = \App\Commodity::where('user_id', $userId)->get();
                    foreach ($commodities as $commodity) {
                        $sortingCount = $commodity->sortingCountByWarehouse($warehouseId);
                        if ($sortingCount > 0) {
                            throw new \Exception('sorting count 大于0, 商品id=' . $commodity->id . ' 仓库id=' . $warehouseId . ' userId=' . $userId);
                        }
                    }
                }
            }

            // 执行
            foreach ($userIds as $userId) {
                foreach ($warehouseIds as $warehouseId) {
                    $commodities = \App\Commodity::where('user_id', $userId)->get();
                    foreach ($commodities as $commodity) {
                        $commodityId = $commodity->id;
                        $storages = \App\WarehousesStorageCommodity::where('warehouse_id', $warehouseId)
                            ->where('commodity_id', $commodityId)
                            ->where('mounted_count', '>', 0)
                            ->get();
                        $this->line($commodityId . '[' . $warehouseId . ']' . ' find ' . count($storages) . '...');

                        foreach ($storages as $storage) {
                            if ($this->option('save') == 1) {
                                $this->line(json_encode($storage->getAttributes()));
                                $storage->mounted_count = 0;
                                $storage->save();
                                $storage->tryRelease();
                                $this->line($storage->id . ' released...');

                                $container = $storage->container;
                                $container->tryRelease();
                            }
                        }

                        $commodity->state = 'disabled';
                        $commodity->save();
                    }
                }

                if ($this->option('disableuser')) {
                    $service = new UserPanelService();
                    $service->changeUserStatus($userId, 'disabled');
                    $this->line('==> ' . $userId . ' user disabled...');
                }
            }
        } finally {
            AppServiceProvider::appBusinessEnd();
        }
    }
}
