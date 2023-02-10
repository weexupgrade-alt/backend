<?php

namespace App\Console\Commands\Manuals\Data;

use Doctrine\DBAL\Schema\Schema;
use Illuminate\Console\Command;
use App\Helper;
use Carbon\Carbon;

class DimensionsCorrect extends Command
{
    private array $allTables = [];

    private array $filteredTables = [];

    private int $recordsCount = 0;

    private array $keys = [
        'dimensions' => [
            'length', 'width', 'height'
        ],
        'actual_dimensions' => [
            'actual_length', 'actual_width', 'actual_height'
        ]
    ];
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:data:dimensionscorrect {action : check(检查),update(校正),restore(恢复)} {--testing : 测试模式，返回影响的记录数}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '检查，校正，恢复数据库中的尺寸数据,长宽高对应最长边，次长边，最短边';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();

        $this->getTables();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        switch ($this->argument('action')) {

            case 'update':
                $this->actionUpdate();
                break;

            case 'restore':
                $this->actionRestore();
                break;

            case 'check':
            default:
                $this->actionCheck();
                break;
        }

        $testing = $this->option('testing');

        if ($testing) {
            return $this->recordsCount;
        }

        $this->info("记录数:" . $this->recordsCount . "\n");
        return 0;
    }

    // 列举zipto中所有的数据表名
    private function getTables()
    {
        $this->allTables = \DB::connection()->getDoctrineSchemaManager()->listTableNames();
    }

    // 过滤存在长宽高字段的表
    private function filterTables($key)
    {
        foreach ($this->allTables as $table) {
            $keyLength = count($this->keys[$key]);
            $matchLength = 0;
            foreach ($this->keys[$key] as $column) {
                if (\Schema::hasColumn($table, $column)) {
                    $matchLength++;
                }
            }
            if ($keyLength == $matchLength) {
                $this->filteredTables[$key][] = $table;
            }
        }
    }

    private function actionCheck()
    {
        $this->recordsCount=0;
        $this->info("开始检查需要校正尺寸的记录");
        foreach (array_keys($this->keys) as $key) {
            $this->filterTables($key);
            $this->checkRecords($key);
        }
    }

    private function actionUpdate()
    {
        $this->recordsCount=0;
        $this->info("开始进行尺寸校正");
        foreach (array_keys($this->keys) as $key) {
            $this->filterTables($key);
            $this->updateRecords($key);
        }
    }

    private function actionRestore()
    {
        $this->recordsCount=0;
        $this->info("开始恢复尺寸校正数据");
        foreach (array_keys($this->keys) as $key) {
            $this->filterTables($key);
            $this->restoreRecords($key);
        }
    }

    // 获取当前时间 格式 Y-m-d G:i:s 
    private function now()
    {
        return Carbon::now()->toDateTimeString();
    }

    // 检查需要校正的记录数量
    private function checkRecords($key)
    {
        $count = [];
        foreach ($this->filteredTables[$key] as $table) {
            $count[$table] = 0;
            $columns = $this->keys[$key];
            array_unshift($columns, 'id');
            $class = $this;
            \DB::table($table)
                ->select($columns)
                ->chunkById(100, function ($records) use ($class, &$count, $table) {
                    foreach ($records as $record) {

                        [$id, $length, $width, $height] = [...array_values((array)$record)];
                        if (!Helper::isDimensionsCorrect($length, $width, $height)) {
                            $class->recordsCount++;
                            $count[$table]++;
                        };
                    }
                });
        }

        
        $this->info("包含字段'".join(",",$this->keys[$key])."'的表与待校正记录数");
        dump($count);
    }

    //获取文件路径
    private function getFilePath($key)
    {
        return 'storage/logs/' . $key . '_correct.json';
    }

    // 进行尺寸校正更新
    private function updateRecords($key)
    {

        $count = [];
        foreach ($this->filteredTables[$key] as $table) {
            
            $count[$table] = 0;

            // 要查询的字段
            $columns = $this->keys[$key];
            // 注入id字段
            array_unshift($columns, 'id');

            $class = $this;
            \DB::table($table)
                ->select($columns)
                ->chunkById(100, function ($records) use ($class, &$count,$table, $key) {
                    foreach ($records as $record) {
                        $data = (array)$record;

                        [$id, $length, $width, $height] = [...array_values($data)];

                        if (!Helper::isDimensionsCorrect($length, $width, $height)) {
                            $log = [];
                            $log['table'] = $table;
                            $log['id'] = $id;
                            $log['from'] = $data;
                            $log['to'] = $class->correct($class->keys[$key], $data);
                            $log['time'] = $class->now();
                            \DB::table($table)->where('id', $id)->update(
                                $log['to']
                            );
                            //dump($log);
                            \File::append($class->getFilePath($key), json_encode($log) . "\n", true);
                            $count[$table]++;
                            $class->recordsCount++;
                        };
                    }
                });
        }
        $this->info("包含字段'".join(",",$this->keys[$key])."'的表和已校正的记录数");
        dump($count);
    }



    //根据文件进行恢复
    private function restoreRecords($key)
    {
        $file = $this->getFilePath($key);

        if (!\File::exists($file)) {
            $this->warn($file . " 文件不存在，无需恢复");
        } else {

            
            $count = [];
            $fileData = \File::get($file);
            $lines = explode("\n", $fileData);
            foreach ($lines as $line) {
                $record = json_decode($line, true);
                dump($record);
                if (isset($record['id'])) {
                   
                    \DB::table($record['table'])->where(
                        'id',
                        $record['id']
                    )->update($record['from']);
                    $this->recordsCount++;
                    if(!isset($count[$record['table']])){
                        $count[$record['table']]=1;
                    }else{
                        $count[$record['table']]++;
                    }
                    
                }
            }
            //将文件移动保存，防止重复恢复
            \File::move($file, $file . "." . str_replace(" ", "_", $this->now()) . ".restored");

            $this->info("包含字段'".join(",",$this->keys[$key])."'的表和已恢复的记录数");
            dump($count);
        }

        
    }

    // 尺寸校正
    private function correct($keys, $data)
    {
        $result = [];

        // $keys = [长，宽，高]
        // 长 = length or actual_length
        // 宽 = width or actual_width
        // 高 = height or actual_height
        $dimensions = [];
        foreach ($keys as $key) {
            // input可以获取任意输入，包括json
            $dimensions[] = $data[$key];
        }
        // $dimensions[长，宽，高]
        // 按照从大到小重新排序，实现`长宽高对应最长边、次长边和最短边`
        rsort($dimensions);
        foreach ($keys as $index => $key) {
            $result[$key] = $dimensions[$index];
        }
        // $result['长' => ? , '宽' => ? ,'高' => ?] 
        return $result;
    }
}
