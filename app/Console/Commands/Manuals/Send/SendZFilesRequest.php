<?php

namespace App\Console\Commands\Manuals\Send;

use App\BulkOutboundOrder;
use Illuminate\Console\Command;

class SendZFilesRequest extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:send:zfiles-request {--orderid=0} {--method=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '手动发送请求到zfiles服务';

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
        $order = BulkOutboundOrder::find($this->option('orderid'));

        if ($this->option('method') == 'mark') {
            $order->markBarcodesToPDF();
        }
    }
}
