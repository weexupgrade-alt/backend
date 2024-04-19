<?php

namespace App\Console\Commands\Ones\CommodityMerge;

use App\Helper;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CreateConflictIdTempData extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:commodity-merge:create-conflict-id-temp-data {--save=0} {--deleteTable=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '创建产品合并冲突id中间数据';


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
     * @return void
     */
    public function handle()
    {
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        $save = (int)$this->option('save');
        $deleteTable = (int)$this->option('deleteTable');
        if (1 == $save) {
            $this->handelMsg('saveData');
        } else {
            $this->handelMsg('dontSaveDate');
        }

        // 删除中间表
        if (1 == $deleteTable) {
            DB::statement('DROP TABLE IF EXISTS tmp_commodities_intersect_bulk_commodities;');
            DB::statement("DROP TABLE IF EXISTS tmp_new_bulk_commodities;");
            DB::statement("DROP TABLE IF EXISTS tmp_new_commodities;");
        }

        // 克隆大宗商品、小包商品表
        DB::statement("CREATE TABLE tmp_new_bulk_commodities (LIKE bulk_commodities INCLUDING ALL);");
        DB::statement("INSERT INTO tmp_new_bulk_commodities SELECT * FROM bulk_commodities;");
        DB::statement("CREATE TABLE tmp_new_commodities (LIKE commodities INCLUDING ALL);");
        DB::statement("INSERT INTO tmp_new_commodities SELECT * FROM commodities;");

        // 创建临时表
        $this->handelMsg('create-temp-table-start');
        DB::statement('
            CREATE TABLE IF NOT EXISTS tmp_commodities_intersect_bulk_commodities (
                id bigint NOT NULL,
                new_id bigint NOT NULL,
                PRIMARY KEY (id)
            );
        ');
        // 雪花 id 唯一
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS unique_new_id ON tmp_commodities_intersect_bulk_commodities (new_id);');
        $this->handelMsg('create-temp-table-success');

        // 查询冲突id
        $this->handelMsg('query-conflict-ids');
        $conflictIds = DB::select('select id from tmp_new_commodities intersect select id from tmp_new_bulk_commodities order by id asc');
        $this->handelMsg('conflictIdsCount:' . count($conflictIds));
        $progressBar = $this->output->createProgressBar(count($conflictIds));
        $progressBar->start();
        $tempData = [];
        foreach ($conflictIds as $key => $conflictId) {
            $tempData[$key] = [
                'id' =>  $conflictId->id,
                'new_id' => self::createSnowtId(),
            ];
            $this->handelMsg('process:' . json_encode($tempData[$key]));
            $progressBar->advance();
        }

        if (1 == $save) {
            DB::table('tmp_commodities_intersect_bulk_commodities')->insert($tempData);
        }

        $progressBar->finish();
        $tempCount = DB::selectOne("
            SELECT COUNT(*) AS totalcount FROM tmp_commodities_intersect_bulk_commodities;
        ");

        if ($tempCount->totalcount == count($conflictIds)) {
            $this->handelMsg('everything is ok');
        } else {
            $this->handelMsg('conflictIdsCount: ' . count($conflictIds) . ' not equal tempCount:' . $tempCount->totalcount, 'error');
        }
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('commodity-merge-temp-data', $msg);
    }

    /**
     * 生成雪花id
     */
    public static function createSnowtId()
    {
        $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
        $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
        return $snowflake->id();
    }
}
