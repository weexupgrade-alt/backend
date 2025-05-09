<?php

namespace App\Console\Commands\Manuals\Sync;

use App\Services\Business\AsyncTask\ExcelReader\Service\SyncEbayOrderExcelReader;
use Illuminate\Console\Command;

class SyncEbayOrderByExcel extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:sync:orders-ebay {--excel=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '从excel文件同步Ebay出库订单';


    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    public function handle()
    {

        $path = $this->option('excel');
        \Excel::import(new SyncEbayOrderExcelReader(), $path);
    }
}
