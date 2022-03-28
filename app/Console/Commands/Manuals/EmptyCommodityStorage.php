<?php

namespace App\Console\Commands\Manuals;

use Illuminate\Console\Command;
use App\User;
use App\Warehouse;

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

        if (str_contains($userIds, ',')) {
            $userIds = explode(',', $userIds);
        } else {
            $userIds = [$userIds];
        }

        foreach ($userIds as $userId) {
            $warehouseIds = Warehouse::columnList('id');
            if ($this->option('warehouseid') != 0) {
                $warehouseIds = [$this->option('warehouseid')];
            }

            foreach ($warehouseIds as $warehouseId) {
            }
        }
    }
}
