<?php

namespace App\Console\Commands\Manuals\Sync;

use App\Helper;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

class SyncExchangeRate extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:sync:exchange-rate';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '从juhe.cn同步汇率';// @codingStandardsIgnoreLine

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
        $url = 'http://op.juhe.cn/onebox/exchange/currency?from=USD&to=CNY&key=39bd3aa059b39efa6b488183b42041b1';
        $res = file_get_contents($url);
        $res = json_decode($res);
        if ($res->error_code == 0) {
            $exchange = $res->result[0]->exchange;
            Redis::set(Helper::REDIS_KEY_PREFIX . 'exchange', $exchange);
        }
        Helper::WriteLog('get_exchange_rate', 'time:' . Carbon::now());
    }
}
