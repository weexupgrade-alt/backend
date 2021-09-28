<?php

namespace App\Console\Commands\UserPanel;


use DB;
use App\Helper;
use App\User;
use App\Warehouse;
use App\BulkCommodity;
use App\Commodity;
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
                // 小包最后一次出库记录
                $bulkCommodities = $user->bulkCommodities;
                // 大宗产品最后一次出库记录
            }

            $this->line("Sync user " . $user->id . " end...");
        }
    }
}
