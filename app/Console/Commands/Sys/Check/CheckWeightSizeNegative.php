<?php

// phpcs:ignoreFile
namespace App\Console\Commands\Sys\Check;

use App\Commodity;
use App\Helper;
use App\InboundOrderBox;
use App\OutboundOrder;
use App\OutboundOrderBox;
use App\PackingMaterial;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CheckWeightSizeNegative extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:check-weight-size-negative {--symbol=} {--sendType=print}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '检查有重量尺寸的字段是否有小于0的值存在异常';

    private const TABLE_OUTBOUND_ORDERS_NAME = 'outboundOrders';
    private const TABLE_BULK_OUTBOUND_ORDER_DELIVERY_BOXES_NAME = 'bulkOutboundOrderDeliveryBoxes';
    private const TABLE_COMMODITIES_NAME = 'commodities';
    private const TABLE_PACKING_MATERIALS_NAME = 'packingMaterials';
    private const TABLE_WAREHOUSE_ENTRY_BOXES_NAME = 'warehouseEntryBoxes';


    private array $tabels = [];

    private string $startAt;
    private string $endAt;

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
        //根据配置切换到主从DB，读自动到从库，写自动到主库
        Helper::switchReadDatabase(true);

        //参数设置
        $symbol = $this->option('symbol') ?? Carbon::now()->format('Y-m-d');
        if ($symbol) {
            $symbol = Carbon::parse($symbol)->setTime(0, 0, 0);
            $lastSymbol = Carbon::parse($symbol)->addDays(-1);
            $this->startAt = $lastSymbol->format('Y-m-d H:i:s');
            $this->endAt = $symbol->format('Y-m-d H:i:s');
        }
        //表名从模型来获取
        $this->setTables();

        //检查
        $allCheck = $this->checkData();

        $haveError = [];
        $dateHours = Carbon::now()->format('Y-m-d H:i');
        $notifyText = "【{$dateHours} - 重量尺寸字段数据检查】 \n";
        //检查是否有异常
        foreach ($allCheck as $check) {
            //存在异常
            if ($check['error']) {
                $haveError[] = $check;
                $notifyText .= $check['msg'] . "\n";
            }
        }
        if (!empty($haveError)) {
            if ($this->option('sendType') == 'print') {
                echo '[' . Carbon::now()->format('Y-m-d H:i:s') . ']---------------------------' . PHP_EOL;
                print_r($notifyText);
                echo PHP_EOL;
            } else {
                //有异常进行飞书告警
                Feishu::sendNotifyText($notifyText, Feishu::LEVEL_ERROR, [
                    Feishu::TAG_STORAGE
                ]);
            }
        } else {
            if ($this->option('sendType') == 'print') {
                echo '[' . Carbon::now()->format('Y-m-d H:i:s') . ']---------------------------' . PHP_EOL;
                print_r($notifyText);
                echo '正常' . PHP_EOL;
                echo PHP_EOL;
            }
        }
    }

    /**
     * @return array
     */
    private function checkData()
    {
        $allCheck = [];
        $check = $this->checkOutboundOrders();
        $allCheck = array_merge($allCheck, $check);

        $check = $this->checkBulkOutboundOrdersDeliveryBoxes();
        $allCheck = array_merge($allCheck, $check);

        $table = $this->tabels[self::TABLE_COMMODITIES_NAME];
        $check = $this->checkOthderWeightSizeTable($table);
        $allCheck = array_merge($allCheck, $check);

        $table = $this->tabels[self::TABLE_PACKING_MATERIALS_NAME];
        $check = $this->checkOthderWeightSizeTable($table);
        $allCheck = array_merge($allCheck, $check);

        $table = $this->tabels[self::TABLE_WAREHOUSE_ENTRY_BOXES_NAME];
        $check = $this->checkOthderWeightSizeTable($table);
        $allCheck = array_merge($allCheck, $check);

        return $allCheck;
    }


    /**
     * @return array
     */
    private function checkOutboundOrders()
    {
        $outboundOrdersTable = $this->tabels[self::TABLE_OUTBOUND_ORDERS_NAME];
        //最多只取10个月以前创建的数据，加快索引筛选数据
        $createdAt = Carbon::now()->subMonths(3);

        //检查小包出库单重量尺寸字段是否有异常
        $sql = "select id from {$outboundOrdersTable} where created_at > ? and updated_at between ? and ?
                and ((weight is not null and weight < 0)
                         or (actual_weight is not null and actual_weight < 0)
                         or (actual_length is not null and actual_length < 0)
                         or (actual_width is not null and actual_width < 0)
                         or (actual_height is not null and actual_height < 0)
                    );";
        $tables = [$outboundOrdersTable];
        $query = DB::select($sql, [$createdAt->format("Y-m-d H:i:s"), $this->startAt, $this->endAt]);
        $return = $this->checkReturn($query, '检查小包出库单重量尺寸字段数据', $sql, $tables);

        return [$return];
    }

    private function checkBulkOutboundOrdersDeliveryBoxes()
    {
        $bulkOutboundOrderDeliveryBoxesTable = $this->tabels[self::TABLE_BULK_OUTBOUND_ORDER_DELIVERY_BOXES_NAME];

        //检查重量字段是否有异常
        $sql = "select id from {$bulkOutboundOrderDeliveryBoxesTable} where weight is not null and weight < 0;";
        $tables = [$bulkOutboundOrderDeliveryBoxesTable];
        $return = $this->checkReturn(DB::select($sql), '检查大宗发货箱子重量尺寸字段数据', $sql, $tables);

        return [$return];
    }

    /**
     * @return array
     */
    private function checkOthderWeightSizeTable(string $table)
    {
        $outboundOrdersTable = $this->tabels[self::TABLE_OUTBOUND_ORDERS_NAME];
        $createdAt = Carbon::now()->subMonths(10);

        //检查重量尺寸字段是否有异常
        $sql = "select id from {$table} where ((weight is not null and weight < 0)
                         or (weight is not null and weight < 0)
                         or (length is not null and length < 0)
                         or (width is not null and width < 0)
                         or (height is not null and height < 0)
                    );";
        $tables = [$table];
        $return = $this->checkReturn(DB::select($sql), '检查重量尺寸字段数据', $sql, $tables);

        return [$return];
    }

    private function setTables()
    {
        if (empty($this->tabels)) {
            $outboundOrderTable = (new OutboundOrder())->getTable();
            $commodityTable = (new Commodity())->getTable();
            $packingMaterialTable = (new PackingMaterial())->getTable();
            $warehouseEntryBoxTable = (new InboundOrderBox())->getTable();
            $bulkOutboundOrderDeliveryBoxesTable = (new OutboundOrderBox())->getTable();
            $this->tabels = [
                self::TABLE_OUTBOUND_ORDERS_NAME => $outboundOrderTable,
                self::TABLE_COMMODITIES_NAME => $commodityTable,
                self::TABLE_PACKING_MATERIALS_NAME => $packingMaterialTable,
                self::TABLE_WAREHOUSE_ENTRY_BOXES_NAME => $warehouseEntryBoxTable,
                self::TABLE_BULK_OUTBOUND_ORDER_DELIVERY_BOXES_NAME => $bulkOutboundOrderDeliveryBoxesTable
            ];
        }
        return true;
    }

    private function checkReturn($checkData, $title, $sql, $table = []): array
    {
        $error = false;
        $msg = "{$title}无异常";
        if (!empty($checkData)) {
            $error = true;
            $msg = "==> {$title}有异常：\n";
            $msg .= "相关数据：" . implode('、', $table) . "\n";
            $msg .= "异常数量：" . count($checkData) . "\n";
            $this->error($msg);
        } else {
            $this->info($msg);
        }
        $return = [
            'sql' => $sql,
            'error' => $error,
            'check_data' => $checkData,
            'title' => $title,
            'msg' => $msg,
            'table' => $table,
        ];
        \Helper::writeLog('check-weight-size-negative', $return);
        return $return;
    }
}
