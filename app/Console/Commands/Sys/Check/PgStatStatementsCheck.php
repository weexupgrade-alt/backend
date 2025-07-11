<?php

namespace App\Console\Commands\Sys\Check;

use App\Services\Internal\Notify\Feishu;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PgStatStatementsCheck extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:check-pg-stat-statements {--orderBy=mean_exec_time} {--limit=20}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '使用pg_stat_statements插件每日统计耗时SQL';

    const ORDER_BY_MEAN_TIME = 'mean_exec_time';             //单次调用最耗时 SQL
    const ORDER_BY_TOTAL_TIME = 'total_exec_time';           //累计总最耗时 SQL
    const ORDER_BY_MEAN_IO = 'mean_io';                     //单次调用最耗IO SQL
    const ORDER_BY_TOTAL_IO = 'total_io';                  //累计总最耗IO SQL

    //名称对应
    const ORDER_BY_NAMES = [
        self::ORDER_BY_MEAN_TIME => '单次调用最耗时SQL',
        self::ORDER_BY_TOTAL_TIME => '累计总最耗时SQL',
        self::ORDER_BY_MEAN_IO => '单次调用最耗IO SQL',
        self::ORDER_BY_TOTAL_IO => '累计总最耗IO SQL',
    ];
    //真实SQL对应
    const ORDER_BY_SQL_MAPS = [
        self::ORDER_BY_MEAN_IO => "(blk_read_time+blk_write_time)/calls",
        self::ORDER_BY_TOTAL_IO => "blk_read_time+blk_write_time",
    ];

    /**
     * Create a new command instance.
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $namespace = 'console_pg_stat_statements';
        $logFileName = 'check-pg-stat-statements';
        $orderBy = $this->option('orderBy');
        $limit = $this->option("limit");
        $limit = intval($limit) > 0 ? $limit : 10;
        //检查是否安装
        $check = DB::select('SELECT * FROM pg_available_extensions WHERE installed_version IS NOT NULL');
        $check = collect($check)->groupBy('name');
        if (!isset($check['pg_stat_statements'])) {
            $error = "pg_stat_statements插件未启用，请检查";
            $this->error($error);
            \Helper::writeLog($logFileName, $error);
            return;
        }
        if (!isset(self::ORDER_BY_NAMES[$orderBy])) {
            $error = "order参数异常，请检查";
            $this->error($error);
            \Helper::writeLog($logFileName, $error);
            return;
        }
        $selectOrderBy = $orderBy;
        if (isset(self::ORDER_BY_SQL_MAPS[$orderBy])) {
            $selectOrderBy = self::ORDER_BY_SQL_MAPS[$orderBy];
        }
        $result = $this->selectPgStatStatements($selectOrderBy, $limit);
        if (count($result) > 1) {
            $name = self::ORDER_BY_NAMES[$orderBy];
            $dateText = "时间：" . date("Y-m-d H:i");
            if (Cache::has($namespace)) {
                $dateText = "时间：" . date("Y-m-d H:i", Cache::get($namespace)) . '~' . date("Y-m-d H:i");
            }
            $notifyText = "----- {$name}每日巡检 " . $dateText . " -----";
            $notifyText .= "\n ----- 序号|SQL|总次数|总时间|平均时间|最大时间|最小时间(秒) -----";
            foreach ($result as $key => $val) {
                $k = intval($key) + 1;
                $notifyText .= " \n {$k}. " . preg_replace('/\s+/', ' ', str_replace("\n", " ", $val->query));
                $notifyText .= '|' . $val->calls . '|' . $this->toSec($val->total_exec_time) . '|' . $this->toSec($val->mean_exec_time);
                $notifyText .= '|' . $this->toSec($val->max_exec_time) . '|' . $this->toSec($val->min_exec_time);
            }
            Feishu::sendNotifyText($notifyText, Feishu::LEVEL_INFO, [
                Feishu::TAG_SYSTEM
            ]);
            \Helper::writeLog($logFileName, ['data' => $result, 'notify_text' => $notifyText]);
        }
        //清理历史的统计信息
        DB::select("select pg_stat_statements_reset()");
        //记录执行时间
        Cache::put($namespace, time());
    }

    /**
     * 获取pg_stat_statements统计数据
     * @param $orderBy
     * @param $limit
     * @return array
     */
    private function selectPgStatStatements($orderBy, $limit)
    {
        return DB::select('SELECT *,userid::regrole FROM pg_stat_statements ORDER BY ' . $orderBy . ' DESC LIMIT ?', [$limit]);
    }

    /**
     * 毫秒转秒
     * @param $milSec
     * @return float
     */
    private function toSec($milSec)
    {
        return round(round($milSec, 4) / 1000, 2);
    }
}
