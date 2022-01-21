<?php

namespace App\Console\Commands\Caches;

use App\BulkOutboundOrder;
use App\Helper;
use App\OutboundOrder;
use Illuminate\Console\Command;

class RefreshOutboundOrderCaches extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'refresh:outbound-order-caches  {--start=0} {--stop=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '重新生成outbound-orders的dataCaches缓存等。';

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
        //一定要把已删除的也带上
        OutboundOrder::withTrashed();
    }
 }
