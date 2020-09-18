<?php

namespace App\Console\Commands\Manuals;

use Illuminate\Console\Command;
use App\User;
use App\Warehouse;
use App\BulkWarehouseStorage;

class EmptyBulkCommodityStorage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'empty:bulk-commodity-storage {--warehouseid=0} {--userid=0} {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '清空大宗产品所有库存';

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

        if (str_contains($userIds, ",")) {
            $userIds = explode(",", $userIds);
        } else {
            $userIds = [$userIds];
        }

        foreach ($userIds as $userId) {
            $warehouseIds = Warehouse::columnList("id");
            if ($this->option('warehouseid') != 0) {
                $warehouseIds = [$this->option('warehouseid')];
            }

            foreach ($warehouseIds as $warehouseId) {
                $storages = BulkWarehouseStorage::where('warehouse_id', $warehouseId)->where('user_id', $userId)->get();

                if (count($storages) > 0) {
                    $this->line("==> " . $userId . " Found bulk storage " . "[" . $warehouseId . "] " . count($storages) . "...");
                }

                if ($this->option('save') != 0) {
                    foreach ($storages as $storage) {
                        foreach ($storage->storageBoxes as $box) {
                            foreach ($box->items as $item) {
                                $item->mounted_count = 0;
                                $item->save();

                                $box->tryRelease();
                                $storage->tryRelease();
                            }
                        }
                        $this->line($storage->container_id . "[" . $warehouseId . "]" . " cleared...");
                    }
                }
            }

            if ($this->option('save') != 0) {
                $user = User::find($userId);
                $user->state = 'disabled';
                $user->save();
                $this->line("==> Disable user " . $userId);
            }
        }
    }
}
