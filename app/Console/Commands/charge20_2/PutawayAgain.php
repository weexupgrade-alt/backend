<?php


namespace App\Console\Commands\Charge20_2;

use App\Helper;
use Illuminate\Console\Command;

class PutawayAgain extends Command
{
    protected $signature = 'test_2:5-putaway-again';

    protected $description = '第五步，再次上架';



    public function handle(){
        $log = 'charge-20-test-log';
        Helper::writeLog($log, "编号1-20的产品，普通批次头程上架，转运。");
        $this->call('test_2:2_2-bulk-warehouse-entry-transport', [
            '--start' => 1,
            '--end' => 20
        ]);

        Helper::writeLog($log, "编号21-40的产品，卡车批次头程上架，转运。");
        $this->call('test_2:2_3-bulk-warehouse-entry-truck-transport', [
            '--start' => 21,
            '--end' => 40
        ]);

        Helper::writeLog($log, "编号41-60的产品，退仓入库上架。");
        $this->call('test_2:2_4-bulk-return-entry', [
            '--start' => 41,
            '--end' => 60
        ]);

        Helper::writeLog($log, "编号61-80的小包产品，先上架10个产品");
        $this->call('test_2:2_0-commodity-to-bulk-entry', [
            '--start' => 61,
            '--end' => 80
        ]);
        Helper::writeLog($log, "编号61-80的产品，小转大，同编号互转，即小包编号81转到大宗编号81的库存里。");
        $this->call('test_2:2_5-common-commodity-to-bulk', [
            '--start' => 61,
            '--end' => 80
        ]);

        Helper::writeLog($log, "编号81-90的产品大转小，先上架10个产品");
        $this->call('test_2:2_0-bulk-to-commodity-entry', [
            '--start' => 81,
            '--end' => 90
        ]);

        Helper::writeLog($log, "编号81-90的产品，大转小，同小转大。");
        $this->call('test_2:2_6-bulk-to-commodity', [
            '--start' => 81,
            '--end' => 90
        ]);

        Helper::writeLog($log, "编号91-100的产品，卡车批次头程上架，非转运。");
        $this->call('test_2:2_1-bulk-warehouse-entry-truck-untransport', [
            '--start' => 91,
            '--end' => 100
        ]);
    }
}
