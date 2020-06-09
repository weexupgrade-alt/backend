<?php

namespace App\Console\Commands\Fixtures;

use App\User;
use App\OutboundOrder;
use App\WarehouseEntry;
use App\WarehouseStorageRake;
use App\WarehouseStorageStack;
use App\InventoryLog;
use App\Services\Inventory\WarehouseManager;
use Illuminate\Console\Command;

class FixUserERPMabangToNormal extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'fix:user-erp-mabang-to-normal';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '用户关联的ERP不再只能用马帮';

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
        // $users = User::whereRaw("erp_account_id is not null or erp_access_token is not null")->get();
        // foreach($users as $user) {
        //     $user->erp_name = 'mabang';
        //     $user->save();
        // }

        // $entry1 = WarehouseEntry::where('entryId', 'A816722004230003')->first();
        // $entry2 = WarehouseEntry::where('entryId', 'A817642004270001')->first();

        // foreach ($entry1->items as $item) {
        //     $rake = WarehouseStorageRake::where('commodity_id', $item->commodity_id)->where('warehouse_id', 1)->first();
        //     $stack = WarehouseStorageStack::where('commodity_id', $item->commodity_id)->where('warehouse_id', 1)->first();

        //     if (!$rake) {
        //         $this->line("Found Empty Rake: " . $entry1->entryId . " -> " . $item->commodity_id . '[' . $item->commodity->barCode . ']');
        //     }

        //     if (!$stack) {
        //         $this->line("Found Empty Stack: " . $entry1->entryId . " -> " . $item->commodity_id . '[' . $item->commodity->barCode . ']');
        //     }
        // }

        // foreach ($entry2->items as $item) {
        //     $rake = WarehouseStorageRake::where('commodity_id', $item->commodity_id)->where('warehouse_id', 1)->first();
        //     $stack = WarehouseStorageStack::where('commodity_id', $item->commodity_id)->where('warehouse_id', 1)->first();

        //     if (!$rake) {
        //         $this->line("Found Empty Rake: " . $entry1->entryId . " -> " . $item->commodity_id . '[' . $item->commodity->barCode . ']');
        //     }

        //     if (!$stack) {
        //         $this->line("Found Empty Stack: " . $entry1->entryId . " -> " . $item->commodity_id . '[' . $item->commodity->barCode . ']');
        //     }
        // }

        // $commodities = [113202, 113203, 113204, 113205, 113206, 113194, 113235, 113237];
        $entry1 = WarehouseEntry::where('entryId', 'A816722004230003')->first();
        $entry2 = WarehouseEntry::where('entryId', 'A817642004270001')->first();

        foreach ($entry1->items as $item) {
            $rake = WarehouseStorageRake::where('commodity_id', $item->commodity_id)->where('warehouse_id', 1)->first();

            if (!$rake) {
                $this->line("Found Empty Rake: " . $entry1->entryId . " -> " . $item->commodity_id . '[' . $item->commodity->barCode . ']');
                $manager = new WarehouseManager();
                $result = $manager->putAway($item->commodity_id, 1, $item->count, InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY, $entry1->entryId);
                $this->line(json_encode($result));
            }
        }

        foreach ($entry2->items as $item) {
            $rake = WarehouseStorageRake::where('commodity_id', $item->commodity_id)->where('warehouse_id', 1)->first();

            if (!$rake) {
                $this->line("Found Empty Rake: " . $entry2->entryId . " -> " . $item->commodity_id . '[' . $item->commodity->barCode . ']');
                $manager = new WarehouseManager();
                $result = $manager->putAway($item->commodity_id, 1, $item->count, InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY, $entry2->entryId);
                $this->line(json_encode($result));
            }
        }
    }
}
