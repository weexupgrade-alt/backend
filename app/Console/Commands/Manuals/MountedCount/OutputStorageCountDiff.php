<?php

namespace App\Console\Commands\Manuals\MountedCount;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Helper;
use App\Services\ExcelWriter\ScanStorageCountDiffWriter;
use App\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

class OutputStorageCountDiff extends Command
{

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mountedCount:OutputStorageCountDiff';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '输出csv：storage_count和mounted_count不一致的地方';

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
        $data = Redis::hgetall(ScanStorageCountDiff::KEY_RESULT);
        ksort($data);
        //Helper::writeLog(ScanStorageCountDiff::LOG, json_encode($data));

        $fileName = 'storage_count_vs_mounted_count.csv';
        $o = new ScanStorageCountDiffWriter($data, $fileName);
        $o->file();
        $this->comment('DONE. |'.storage_path($fileName));
    }
}
