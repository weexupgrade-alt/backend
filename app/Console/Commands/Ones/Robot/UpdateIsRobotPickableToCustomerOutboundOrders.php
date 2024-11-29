<?php

namespace App\Console\Commands\Ones\Robot;

use App\OutboundOrder;
use Illuminate\Console\Command;

class UpdateIsRobotPickableToCustomerOutboundOrders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:update-is-robot-pickable-to-customer-outbound-orders {--confirm=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '更新等待分拣的平台自提出库单是否支持机器人拣货';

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
        $warehouseId = 1; // 只有 IL1 启用机器人

        $allCount = 0;
        $robotPickableCount = 0; // 支持机器人拣货
        $notRobotPickableCount = 0; // 不支持机器人拣货

        $orderQuery = OutboundOrder::query()
            ->where('warehouse_id', $warehouseId)
            ->whereIn('order_type', [OutboundOrder::TYPE_CUSTOMER_LABEL, OutboundOrder::TYPE_BILL_TO_THIRD])
            ->where('is_robot_pickable', '!=', true)
            ->where('stock_sufficiency', true)
            ->where('state', OutboundOrder::STATE_WAITING_FOR_SORT);

        $allCount = $orderQuery->count();

        $this->info("总数 {$allCount}");

        if ($this->option('confirm') !== 'yes') {
            $this->confirm("是否开始更新？");
        }

        foreach ($orderQuery->cursor() as $order) {
            $isRobotPickable = $order->checkRobotPickable();
            if ($isRobotPickable) {
                $robotPickableCount++;
            } else {
                $notRobotPickableCount++;
            }
        }

        $this->info("总数 {$allCount}，机器人可拣货 {$robotPickableCount}，非机器人可拣货 {$notRobotPickableCount}");
    }
}
