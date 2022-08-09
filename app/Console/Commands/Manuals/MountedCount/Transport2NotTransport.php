<?php

namespace App\Console\Commands\Manuals\MountedCount;

use App\BulkCommodity;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\InventoryLog;
use App\Services\Charge\Manager\ChargeManager;
use App\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;

class Transport2NotTransport extends Command
{

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mounted:Transport2NotTransport {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '把转运的换成非转运的';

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
     * @return void
     * @throws
     */
    public function handle()
    {
        // 【根据不同用户的不同问题，写不同的外部代码，调用多个内部command，协作来完成一个完整的流程。】

        // 【以下针对问题：#503 清空82286在TX1的所有转运库存，然后把这些库存以非转运的方式上回去】

        $userId = 80000;
        $warehouseId = 3;
        $toSave = $this->option('save') == 1 ? true : false;
        $issueId = '#503'; //记录log里
        $clearInType = [BulkWarehouseStorage::TYPE_TRANSPORT_BOX, BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK];
        $specificAddCount = [ //指明增加的数量。比如有些商品因为已经发货了部分数量，那么它们不能转化这部分数量.
            96648 => ['addCount' => 1],
        ];

        /*$userId = 82286;
        $warehouseId = 11;
        $toSave = $this->option('save') == 1 ? true : false;
        $issueId = '#503'; //记录log里
        $clearInType = [BulkWarehouseStorage::TYPE_TRANSPORT_BOX, BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK];
        $specificAddCount = [
            96648 => [
                'addCount' => 384,
            ],
            94715 => [
                'addCount' => 928,
            ],
        ];*/

        $this->comment('START '.$userId.'|'.$warehouseId.'| toSave='.(int)$toSave);
        \DB::transaction(function () use ($userId, $warehouseId, $clearInType, $specificAddCount, $issueId, $toSave) {
            $storages = BulkWarehouseStorage::where('warehouse_id', $warehouseId)
                ->where('user_id', $userId)
                ->whereIn('type', $clearInType)
                ->get();

            if (count($storages) > 0) {
                $this->line('==> ' . $userId . ' Found bulk storages ' . '[' . $warehouseId . '] ' . count($storages) . '...');
            }

            $sourceCommodities = [];
            foreach ($storages as $storage) {
                foreach ($storage->storageBoxes as $box) {
                    $_boxItemIds = [];
                    $_itemComIds = [];
                    foreach ($box->items as $_item) {
                        $_boxItemIds[] = $_item->id;
                        $_itemComIds[] = $_item->commodity_id;

                        if (!isset($sourceCommodities[$_item->commodity_id])) $sourceCommodities[$_item->commodity_id] = 0;
                        $sourceCommodities[$_item->commodity_id] += $_item->mounted_count;
                    }
                    // 日志里，都需要备注原因，这是一个特殊操作产生的
                    $logMeta = [
                        'action' => 'special_scatter_outbound',
                        'details' => 'for '.$issueId,
                        'source_storage_type' => $storage->type,
                        'source_box_id' => $box->id,
                    ];
                    $this->line('==> ' . $userId . ' to empty box ' . '[' . $box->id . '] ' . json_encode($_itemComIds).'|'. json_encode($logMeta));
                    if ($toSave) {
                        // 清空箱子
                        SpecEmptyBulkCommodityStorage::emptyBox($userId, $box, $logMeta);
                    }

                }
                $this->line('BulkWarehouseStorage: ' . $storage->container_id . '[' . $warehouseId . ']' . ' cleared...');
            }

            foreach ($sourceCommodities as $_commodityId => $_sCount) {
                // 日志里，都需要备注原因，这是一个特殊操作产生的
                $logMeta = [
                    'action' => 'special_scatter_put_away',
                    'details' => 'for '.$issueId,
                    'specific_add_count' => null,
                ];
                $addCount = $_sCount;
                if (array_key_exists($_commodityId, $specificAddCount)
                    && isset($specificAddCount[$_commodityId]['addCount'])) {
                    $addCount = $specificAddCount[$_commodityId]['addCount'];
                    $logMeta['specific_add_count'] = $specificAddCount[$_commodityId]['addCount'];
                }

                $this->line('==> ' . $userId . ' to put away ' . '[' . $_commodityId . '] ' . $addCount.'|'. json_encode($logMeta));
                // 分配储位，特殊零星上架
                $isTruck = FALSE; // 看这个怎么搞。因为是可能从多个储位合并过来统一上架的，那么怎么知道是否卡车？
                if ($toSave) {
//                    SpecNewContainerScatPutAway::deal($userId, $_commodityId, $warehouseId, $addCount, $isTruck, $logMeta);
                }
            }
        });
    }
 }
