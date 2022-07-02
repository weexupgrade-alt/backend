<?php

namespace App\Console\Commands\Manuals;

use Illuminate\Console\Command;
use App\Exceptions\LogicException;

class ScanStorageCountDiff extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'scan:StorageCountDiff';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '扫描storage_count和mounted_count不一致的地方';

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
        $storageCountField = 'storage_count';

        // 先把boxItem的实际库存全部扫出来。


        // 把item的实际库存，和storage_count比较一下，分别列出有差异的值；
        // 以及item有、storage_count没的商品；以及item没，storage_count有的商品。

    }
}
