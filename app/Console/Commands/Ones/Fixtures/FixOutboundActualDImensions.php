<?php

namespace App\Console\Commands\Ones\Fixtures;

use Illuminate\Console\Command;
use App\OutboundOrder;
use Carbon\Carbon;

class FixOutboundActualDImensions extends Command
{
    
    private $states = ['draft','accounting_inventory','waiting_for_sort','sorting','sorted'];
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:fixtures:fix-outbound-actual-dimensions {action : check(检查),update(校正),restore(恢复)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '修复Outbound Order中误写的实际长宽高';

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

        return 0;
    }
    

    private function actionCheck()
    {
        $this->recordsCount=0;
        $this->info("开始检查需要校正实际长宽高的记录");
        $this->checkRecords();
        
    }

    private function actionUpdate()
    {
        $this->recordsCount=0;
        $this->info("开始进行尺寸校正");
        $this->updateRecords();
    }

    private function actionRestore()
    {
        $this->recordsCount=0;
        $this->info("开始恢复尺寸校正数据");
        $this->restoreRecords();
        
    }

    // 获取当前时间 格式 Y-m-d G:i:s 
    private function now()
    {
        return Carbon::now()->toDateTimeString();
    }

    // 检查需要校正的记录数量
    private function checkRecords()
    {
        $query = OutboundOrder::query();
        $query->whereIn('state',$this->states);
        $query->where(function ($_query)  {
            $_query->orWhere('actual_length', '>',0); 
            $_query->orWhere('actual_width', '>',0); 
            $_query->orWhere('actual_height', '>',0); 
        });
        dump($query->toSql());
        $count = $query->count();
        dd($count);
        
    }

    //获取文件路径
    private function getFilePath($key)
    {
        return 'storage/logs/' . $key . '_correct.json';
    }

    // 进行尺寸校正更新
    private function updateRecords()
    {

        $count = 0;

        $query = OutboundOrder::query();
        $query->whereIn('state',$this->states);
        $query->where(function ($_query)  {
            $_query->orWhere('actual_length', '>',0); 
            $_query->orWhere('actual_width', '>',0); 
            $_query->orWhere('actual_height', '>',0); 
        });

        $orders = $query->get();
        
        foreach ($orders as $order) {
            $log = [];
            $log['id'] = $order->id;
            $log['order_id'] = $order->orderId;
            $log['actual_length'] = $order->actual_length;
            $log['actual_width'] = $order->actual_width;
            $log['actual_height'] = $order->actual_height;
            $log['time'] = $this->now();
            $order->actual_length = null;
            $order->actual_width = null;
            $order->actual_height = null;
            $order->save();

            \File::append($this->getFilePath("fix_outbound_orders_actual_dimensions"), json_encode($log) . "\n", true);
            $count++;
        }
        $this->info("共存在记录数".count($orders));
        $this->info("已修复记录数{$count}");
    }



    //根据文件进行恢复
    private function restoreRecords()
    {
        $file = $this->getFilePath("fix_outbound_orders_actual_dimensions");

        if (!\File::exists($file)) {
            $this->warn($file . " 文件不存在，无需恢复");
        } else {

            
            $count = 0;
            $fileData = \File::get($file);
            $lines = explode("\n", $fileData);
            $total = count($lines);
            foreach ($lines as $line) {
                $record = json_decode($line, true);
                if (isset($record['id'])) {
                    dump($record);
                    $order = OutboundOrder::find($record['id']);
                    $order->actual_length = $record['actual_length'];
                    $order->actual_width = $record['actual_width'];
                    $order->actual_height = $record['actual_height'];
                    $order->save();
                    $count++;
                }
            }
            //将文件移动保存，防止重复恢复
            \File::move($file, $file . "." . str_replace(" ", "_", $this->now()) . ".restored");

            $able = $total-1; //按行分割的时候会多出一条
            $this->info("可恢复的记录数{$able}");
            $this->info("已恢复的记录数{$count}");
            
        }

        
    }

    
}
