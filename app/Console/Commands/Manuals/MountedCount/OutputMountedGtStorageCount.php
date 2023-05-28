<?php

namespace App\Console\Commands\Manuals\MountedCount;

use App\Services\ExcelWriter\ScanStorageCountDiffWriter;
use App\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

class OutputMountedGtStorageCount extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:mounted-count:output-mounted-gt-storage-count';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '输出csv：Mounted Greater than  StorageCount';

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
        $oriData = Redis::hgetall(ScanStorageCountDiff::KEY_RESULT);
        ksort($oriData);

        $warehouses = Warehouse::query()->get();
        $data = [];
        foreach ($oriData as $oriD) {
            $d = json_decode($oriD, true);
            $shouldInclude = false;
            foreach ($warehouses as $w) {
                if ($d['warehouses'][$w->code]['mounted_count'] > $d['warehouses'][$w->code]['storage_count']) {
                    $shouldInclude = true;
                } else {
                    $d['warehouses'][$w->code]['mounted_count'] = '-';
                    $d['warehouses'][$w->code]['storage_count'] = '-';
                }
            }

            if ($shouldInclude) {
                $data[] = $d;
            }
        }

        $fileName = 'mounted_count_is_greater.csv';
        $o = new ScanStorageCountDiffWriter($data, $fileName);
        $o->file();
        $this->comment('DONE. |' . storage_path($fileName));
    }
}
