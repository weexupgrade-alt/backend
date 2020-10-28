<?php

namespace App\Console\Commands\Manuals;

use Illuminate\Console\Command;
use App\User;
use App\Warehouse;
use App\WarehouseStorageRake;
use App\WarehouseStorageStack;

class EmptyCommodityStorage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'empty:commodity-storage {--warehouseid=0} {--userid=0} {--disableuser=0} {--save=0}';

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
                $rakes = WarehouseStorageRake::where('warehouse_id', $warehouseId)->whereHas('commodity', function ($q) use ($userId) {
                    $q->where('user_id', $userId);
                })->get();

                if (count($rakes) > 0) {
                    $this->line("==> " . $userId . " Found rake storage " . "[" . $warehouseId . "] " . count($rakes) . "...");
                }

                if ($this->option('save') != 0) {
                    foreach ($rakes as $rake) {
                        $rake->count = 0;
                        $rake->save();
                        $this->line($rake->container_id . "[" . $warehouseId . "]" . " cleared...");
                    }
                }

                $stacks = WarehouseStorageStack::where('warehouse_id', $warehouseId)->whereHas('commodity', function ($q) use ($userId) {
                    $q->where('user_id', $userId);
                })->get();

                if (count($stacks) > 0) {
                    $this->line("==> " . $userId . " Found stack storage " . "[" . $warehouseId . "] " . count($stacks) . "...");
                }

                if ($this->option('save') != 0) {
                    foreach ($stacks as $stack) {
                        $stack->count = 0;
                        $stack->save();
                        $this->line($stack->container_id . "[" . $warehouseId . "]" . " cleared...");
                    }
                }
            }

            if ($this->option('save') != 0 && $this->option('disableuser') != 0) {
                $user = User::find($userId);
                $user->state = 'disabled';
                $user->save();
                $this->line("==> Disable user " . $userId);
            }
        }
    }
}
