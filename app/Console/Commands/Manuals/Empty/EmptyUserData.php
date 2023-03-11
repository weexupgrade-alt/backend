<?php

namespace App\Console\Commands\Manuals\Empty;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBoxItem;
use App\Commodity;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryError;
use Illuminate\Console\Command;
use App\UserBill;
use App\UserStatement;
use App\WarehouseEntry;

class EmptyUserData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:empty:user-data {--userid=0} {--disableuser=0} {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '清空指定用户数据';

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
        $userIds = $this->option('userid');

        if ($userIds == 0) {
            return;
        }

        if (str_contains($userIds, ',')) {
            $userIds = explode(',', $userIds);
        } else {
            $userIds = [$userIds];
        }

        foreach ($userIds as $userId) {
            $this->line('==> Empty user ' . $userId);

            if ($this->option('save') != 0) {
                // 小包产品
                $count = Commodity::withTrashed()->where('user_id', $userId)->count();
                if ($count > 0) {
                    Commodity::withTrashed()->where('user_id', $userId)->forceDelete();
                }
                $this->line('==> Empty Commodity: ' . $count);

                // 大宗产品
                $commodities = BulkCommodity::withTrashed()->where('user_id', $userId)->get();
                foreach ($commodities as $commodity) {
                    BulkWarehouseEntryBoxItem::where('commodity_id', $commodity->id)->delete();
                }
                $count = count($commodities);
                if ($count > 0) {
                    BulkCommodity::withTrashed()->where('user_id', $userId)->forceDelete();
                }
                $this->line('==> Empty BulkCommodity: ' . $count);

                // 小包订单
                $count = OutboundOrder::withTrashed()->where('user_id', $userId)->count();
                if ($count > 0) {
                    OutboundOrder::withTrashed()->where('user_id', $userId)->forceDelete();
                }
                $this->line('==> Empty OutboundOrder: ' . $count);

                // 大宗订单
                $count = BulkOutboundOrder::withTrashed()->where('user_id', $userId)->count();
                if ($count > 0) {
                    BulkOutboundOrder::withTrashed()->where('user_id', $userId)->forceDelete();
                }
                $this->line('==> Empty BulkOutboundOrder: ' . $count);

                // 小包头程
                $count = WarehouseEntry::withTrashed()->where('user_id', $userId)->count();
                if ($count > 0) {
                    WarehouseEntry::withTrashed()->where('user_id', $userId)->forceDelete();
                }
                $this->line('==> Empty WarehouseEntry: ' . $count);

                // 大宗头程
                $entries = BulkWarehouseEntry::withTrashed()->where('user_id', $userId)->get();
                foreach ($entries as $entry) {
                    $entry->boxes()->delete();
                }
                $count = count($entries);
                if ($count > 0) {
                    BulkWarehouseEntry::withTrashed()->where('user_id', $userId)->forceDelete();
                }
                $this->line('==> Empty BulkWarehouseEntry: ' . $count);

                // 退件订单
                $count = ReturnOrder::withTrashed()->where('user_id', $userId)->count();
                if ($count > 0) {
                    ReturnOrder::withTrashed()->where('user_id', $userId)->forceDelete();
                }
                $this->line('==> Empty ReturnOrder: ' . $count);

                // 退仓计划
                $count = ReturnPlanEntry::withTrashed()->where('user_id', $userId)->count();
                if ($count > 0) {
                    ReturnPlanEntry::withTrashed()->where('user_id', $userId)->forceDelete();
                }
                $this->line('==> Empty ReturnPlanEntry: ' . $count);

                // 金额流水
                $count = UserStatement::where('user_id', $userId)->count();
                if ($count > 0) {
                    UserStatement::where('user_id', $userId)->delete();
                }
                $this->line('==> Empty UserStatement: ' . $count);

                // 账单
                $count = UserBill::where('user_id', $userId)->count();
                if ($count > 0) {
                    UserBill::where('user_id', $userId)->delete();
                }
                $this->line('==> Empty UserBill: ' . $count);

                // 异常货物
                $count = ReturnPlanEntryError::withTrashed()->where('user_id', $userId)->count();
                if ($count > 0) {
                    ReturnPlanEntryError::withTrashed()->where('user_id', $userId)->forceDelete();
                }
                $this->line('==> Empty ReturnPlanEntryError: ' . $count);

                if ($this->option('disableuser') != 0) {
                    $user = \App\User::find($userId);
                    $user->state = 'disabled';
                    $user->save();
                    $this->line('==> Disable user ' . $userId);
                }
            }
        }
    }
}
