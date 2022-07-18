<?php

namespace App\Console\Commands\Manuals;

use App\BulkCommodity;
use App\BulkWarehouseBox;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\InventoryLog;
use App\ModelLog;
use App\Services\Charge\Manager\ChargeManager;
use App\User;
use App\Warehouse;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;

class SpecNewContainerScatPutAway extends Command
{

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mounted:SpecNewContainerScatPutAway';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '大宗新分储位后特殊零星上架';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    public static function log($msg) {
        Helper::writeLog('mounted_count', $msg);
    }

    /**
     * Execute the console command.
     * @return void
     * @throws
     */
    public function handle()
    {
        //TODO 任何时候调用本脚本，都需要重新确认是否还适应最新的项目代码逻辑。比如：现在是storage_count还是total_mounted_count还是没有

        $userId = 0;
        $commodityId = 0;
        $warehouseId = 0;
        $addCount = 0;

        // app/Http/Controllers/Admin/BulkScatteredPutAwayController.php
        // app/BulkWarehouseEntry.php->runCharge()
        // app/Services/Inventory/Manager/BulkWarehouseEntryManager.php
        // app/Services/Inventory/BulkWarehouseManager.php
        // app/BulkWarehouseStorage.php

        static::log('START '.__class__);
        $this->comment('START '.__class__);

        try {
            $commodity = BulkCommodity::findOrFail($commodityId);
            if ($commodity->user_id !== $userId) throw new \Exception('c not user');
            $warehouse = Warehouse::findOrFail($warehouseId);

            \DB::transaction(function () use ($commodity, $warehouse) {
                // #503 计费时间就不用追溯原始的头程订单的上架时间了，就按处理完之后重新零星上架的时间开始计就可以了
                $putOnAt = Carbon::now();

                $bulkWarehouseBox = BulkWarehouseBox::putAwayBuild(
                    $barcodes,
                    $warehouse->id,
                    scaterPutAway, //TODO 这个要看清楚怎么搞，看其它的source是在哪里定义，还是说用InventoryLog定义好的
                    null,
                    $???_isTruck,
                    false
                );

                //创建上架批次记录
                $storageBatch = new BulkWarehousesPutStorageBatch();
                $storageBatch->user_id = $bulkWarehouseBox->userId();
                $storageBatch->warehouse_id = $bulkWarehouseBox->warehouseId();
                $storageBatch->source = $bulkWarehouseBox->sourceFrom();
                $storageBatch->source_id = xxx;
                $storageBatch->put_at = $putOnAt;
                $storageBatch->save();

                // 储位变更
                // 大宗/退仓 储位/Box/BoxItems的占用
                $changed = BulkWarehouseStorage::putAway($bulkWarehouseBox);

                //TODO 记录modelLog等。零星上的非转运库存所产生的出入库日志里，都需要备注原因，这是一个特殊操作产生的

                $log = "储位:{$container_id},类型:{$container->type},来源:{$container->source},商品:{$commodity_id},上架到批次:{$puton_item->id},数量{$count}";
                Helper::writeLog('bulk-scatter', $log);

                $meta = [
                    'action' => special action mark,
                    'details' => special details and reasons,
                    'before_container_history' => id,
                    'before_box_items' => [ids],
                    'before_mounted_count' => ,
                    'no_transfer_count' => no transfer count, //原始储位上没有转化直接消掉的mounted_count是多少。
                ];
                $params = [
                    'meta' => $meta,
                    'event' => InventoryLog::EVENT_BULK_SCATTERED_CHANGE,
                    'warehouse_id' => $warehouse->id,
                    'change_method' => InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
                    'add_quantity' => $count,
                    'deduce_quantity' => 0,
                    'before_quantity' => $before_count,
                    'after_quantity' => $type == 'add' ? $before_count + $count : $before_count - $count,
                    'commodity_id' => $commodity->id,
                    'commodity_name' => $commodity->declareChineseName,
                    'commodity_barcode' => $commodity->barCode,
                    'user_id' => $commodity->user_id,
                    'container_id' => $container->id,
                    'container' => $container->container_id,
                ];
                $commodity->logs()->save(
                    ModelLog::build($params)
                );
            });



        }catch (\Exception $e) {
            static::log('ERROR:'.Helper::exceptionSimpleMsg($e));
            throw $e;
        }
    }
 }
