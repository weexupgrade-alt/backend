<?php

namespace App\Console\Commands\UserPanel;


use DB;
use App\Helper;
use App\User;
use App\Warehouse;
use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\Commodity;
use App\OutboundOrder;
use Carbon\Carbon;
use Illuminate\Console\Command;
use PHPUnit\TextUI\Help;

class InitUserPanelData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'user-panel:init-data {--step=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '同步并初始化数据到 UserPanel 服务';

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
        $service = app('user_panel');
        $users = User::all();
        $warehouses = Warehouse::all();

        foreach ($users as $user) {
            $this->line("Sync user " . $user->id . " start...");

            if ($this->option('step') == 1) {
                $service->pushUser($user);
            }

            if ($this->option('step') == 2) {
                $this->line("Sync invoices and statements...");
                if ($user->balance < 0) {
                    $name = 'USER_TRANSFER';
                    $mode = 'once';
                    $warehouseId = 0;
                    $amount = abs($user->balance);

                    $service->request("User Transfer", "POST", "/users/{$user->id}/pay", [
                        "json" => [
                            "details" => [
                                "name" => $name,
                                "plan_amount" => $amount,
                                "charged_at" => Carbon::now("UTC"),
                                "identifier_type" => "{$user->id}",
                                "identifier" => "UserTransfer",
                                "mode" => $mode,
                            ],
                            "warehouse_id" => $warehouseId,
                            "amount" => $amount,
                            "remark" => "{$name} {$user->id}",
                            "force_cost" => true
                        ],
                    ]);
                }
            }

            if ($this->option('step') == 3) {
                $this->line("Sync commodity logs...");
                $commodities = $user->commodities;
                foreach ($commodities as $commodity) {
                    $sku = $commodity->SKU;
                    $order = OutboundOrder::query()
                        ->whereHas('items.commodity', function ($query) use ($sku) {
                            $query->where('SKU', $sku);
                        })
                        ->where("state", OutboundOrder::STATE_FINISHED)
                        ->orderBy('id', 'desc')
                        ->first();
                    if (!$order) continue;
                    $service->writeProductLog(
                        $user,
                        $order->warehouse_id,
                        $commodity->id,
                        Commodity::class,
                        "outbound",
                        ["created_at" => $order->created_at]
                    );
                }

                $bulkCommodities = $user->bulkCommodities;
                foreach ($bulkCommodities as $commodity) {
                    $barCode = $commodity->barCode;
                    $order = BulkOutboundOrder::query()
                        ->whereHas('items.commodity', function ($query) use ($barCode) {
                            $query->where('barCode', $barCode);
                        })
                        ->where("state", BulkOutboundOrder::STATE_FINISHED)
                        ->orderBy('id', 'desc')
                        ->first();
                    if (!$order) continue;
                    $service->writeProductLog(
                        $user,
                        $order->warehouse_id,
                        $commodity->id,
                        BulkCommodity::class,
                        "outbound",
                        ["created_at" => $order->created_at]
                    );
                }
            }

            $this->line("Sync user " . $user->id . " end...");
        }
    }
}
