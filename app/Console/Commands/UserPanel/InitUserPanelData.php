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
    protected $signature = 'user-panel:init-data {--step=0} {--skip=0}';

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
        $this->line("Found " . count($users) . " users....");
        $warehouses = Warehouse::all();

        if ($this->option('step') == 6) {
            $start = time();
            $this->line("Sync statements... id > ".$this->option('skip'));
            $statements = \App\UserStatement::where("id", ">", $this->option('skip'))->limit(100000)->orderBy("id", "asc")->get();
            $uuid = Helper::createUuid();
            $allcount = count($statements);
            foreach($statements as $key=>$statement) {
                $this->line($statement->statementId . "," . $statement->id . "..." . $key . "/" . $allcount);
                $service->request("User Statement Transfer", "POST", "/statements/sync", [
                    "json" => [
                        "statement_id" => $statement->statementId,
                        "before_amount" => $statement->beforeAmount,
                        "after_amount" => $statement->afterAmount,
                        "in" => $statement->in,
                        "out" => $statement->out,
                        "user_id" => $statement->user_id,
                        "created_at" => $statement->created_at,
                        "updated_at" => $statement->updated_at,
                        "remark" => $statement->remark,
                        "order_id" => $statement->order_id,
                        "meta" => $statement->meta,
                        "warehouse_id" => 0,
                        "request_uuid" => $uuid,
                    ],
                ]);
            }
            $this->line("Total " . (time()-$start)/60 . " minutes...");
            return;
        }

        foreach ($users as $user) {
            $this->line("Sync user " . $user->id . " start...");

            if ($this->option('step') == 1) {
                $service->pushUser($user);
            }

            if ($this->option('step') == 2) {
                $this->line("Sync invoices and statements...");
                if ($user->balance > 0) {
                    $name = 'USER_TRANSFER';
                    $mode = 'once';
                    $warehouseId = 0;
                    $amount = abs($user->balance);
                    $service->request("User Transfer", "POST", "/users/{$user->id}/charge", [
                        "json" => [
                            "warehouse_id" => $warehouseId,
                            "amount" => $amount,
                            "remark" => "{$name} {$user->id}",
                            "is_online" => false,
                        ],
                    ]);
                }
            }

            if ($this->option('step') == 3) {
                $this->line("Sync invoices and statements...");
                if ($user->balance < 0) {
                    $name = 'USER_TRANSFER';
                    $mode = 'once';
                    $warehouseId = 0;
                    $amount = abs($user->balance);

                    $service->request("User Transfer", "POST", "/users/{$user->id}/pay", [
                        "json" => [
                            "details" => [[
                                "name" => $name,
                                "plan_amount" => $amount,
                                "charged_at" => Carbon::now("UTC"),
                                "identifier_type" => "{$user->id}",
                                "identifier" => "UserTransfer",
                                "mode" => $mode,
                            ]],
                            "warehouse_id" => $warehouseId,
                            "amount" => $amount,
                            "remark" => "{$name} {$user->id}",
                            "force_cost" => true
                        ],
                    ]);
                }
            }

            if ($this->option('step') == 4) {
                $this->line("Sync bills...");
                $name = 'USERBILL_TRANSFER';
                $mode = 'once';
                $warehouseId = 0;
                $amount = \App\UserBill::where('user_id', $user->id)->where('status', 0)->sum('amount');

                if ($amount <= 0) continue;

                $service->request("UserBill Transfer", "POST", "/users/{$user->id}/pay", [
                    "json" => [
                        "details" => [[
                            "name" => $name,
                            "plan_amount" => $amount,
                            "charged_at" => Carbon::now("UTC"),
                            "identifier_type" => "{$user->id}",
                            "identifier" => "UserBillTransfer",
                            "mode" => $mode,
                        ]],
                        "warehouse_id" => $warehouseId,
                        "amount" => $amount,
                        "remark" => "{$name} {$user->id}",
                        "force_cost" => true
                    ],
                ]);
            }

            if ($this->option('step') == 5) {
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

            if ($this->option('step') == 7) {
                $this->line("Sync discounts...");
                foreach($warehouses as $warehouse) {
                    if ($warehouse->id == 2) continue;
                    $service->request("User Discounts", "POST", "/discounts/u/{$user->id}/save", [
                        "json" => [
                            "warehouse_id" => $warehouse->id,
                            "name" => 'handle',
                            "product_type" => "commodity",
                            "mode" => "default",
                            "config_draft" => [
                                "value" => 0.8
                            ],
                        ],
                    ]);
                }
            }

            $this->line("Sync user " . $user->id . " end...");
        }
    }
}
