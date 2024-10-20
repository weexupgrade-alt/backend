<?php

namespace App\Console\Commands\Sys\Currency;

use App\BulkOutboundOrder;
use App\BulkStorageHistory;
use App\BulkWarehouseEntry;
use App\BulkWarehousesPutCommodityBatch;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\ChargeDetail;
use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\PackingMaterial;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\Services\Notify\Feishu;
use App\Services\UserPanel\UserPanelService;
use App\Warehouse;
use App\WarehouseEntry;
use App\WarehousesPutCommodityBatch;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Collection;

class CheckCurrencyConsistenceCommand extends \Illuminate\Console\Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:check-currency-consistence {--symbol=""} {--sendType=print}';

    //sample: php artisan sys:check-currency-consistence --symbol='2022-03-20'

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '检测扣费过程中，币种是否保持一致性。';

    public array $errorsMsg = [];

    protected array $schemeOneModelClass = [
        //BulkOutboundOrder::class,
        OutboundOrder::class
    ];
    protected array $schemeTwoModelClass = [
        WarehousesStorageCommodity::class,
        WarehouseEntry::class,
        //BulkWarehouseEntry::class,
        ReturnOrder::class,
        ReturnPlanEntry::class,
        BulkStorageHistory::class,
        //BulkWarehousesPutCommodityBatch::class,
        WarehousesPutCommodityBatch::class,
    ];

    // 每次拿取的数据条数
    private int $dataCountNum = 1000;

    private Collection|null $allPackingMaterials = null;

    public function handle(): void
    {
        //根据配置切换到主从DB，读自动到从库，写自动到主库
        Helper::switchReadDatabase(true);

        $symbol = $this->option('symbol');
        $symbol = Carbon::parse($symbol)->setTime(23, 50, 0);
        $endAt = $symbol->format('Y-m-d H:i:s');
        $lastSymbol = Carbon::parse($symbol)->addDays(-1);
        $startAt = $lastSymbol->format('Y-m-d H:i:s');

        $startUtcAt = $lastSymbol->setTimezone('UTC')->format('Y-m-d H:i:s');
        $endUtcAt = $symbol->setTimezone('UTC')->format('Y-m-d H:i:s');
        // 采用方案二和方案一的混合版本
        // 可以直接从订单确定一定有费用的表 采用方案二来检测
        // BulkOutboundOrder    大宗出库单
        // OutboundOrder        小包出库单

        // 无法从订单确认一定有费用的表   采用方案一来检测
        // WarehouseEntry       小包头程入库单
        // BulkWarehouseEntry   大宗头程入库单
        // ReturnPlanEntry      退仓计划
        // BulkStorageHistory    大宗储位收费
        // WarehousesStorageCommodity   大宗储位
        // BulkWarehousesPutCommodityBatch  // 小包储位
        // ReturnOrder          退件单

        // 方案二，从原始订单来拿取
        /*
        BulkOutboundOrder::query()
            ->whereBetween('updated_at', [$startAt, $endAt])
            ->where('state', BulkOutboundOrder::STATE_FINISHED)
            ->where('created_at', '>=', '2023-01-01 00:00:00')
            ->chunkById($this->dataCountNum, function ($rows) {
                $orderIds = [];
                foreach ($rows as $row) {
                    $priceTable = $row->price_table;
                    if (!empty($priceTable['sum']) && $priceTable['sum'] > 0) {
                        $orderIds[] = $row->id;
                    }
                }
                if (count($orderIds) > 0) {
                    // 去用户面板批量拿取数据
                    $queryData = [
                        'identifiers' => $orderIds,
                        'identifier_type' => BulkOutboundOrder::class,
                    ];
                    $responseData = $this->getUserPanelInvoicesData($queryData);
                    foreach ($rows as $row) {
                        if (in_array($row->id, $orderIds)) {
                            // 错误已经在流程中记录
                            $this->schemeTwoProcess($row, $responseData, BulkOutboundOrder::class);
                        }
                    }
                }
            });
        */

        OutboundOrder::query()
            ->whereBetween('updated_at', [$startAt, $endAt])
            ->where('state', OutboundOrder::STATE_FINISHED)
            ->where('created_at', '>=', '2023-01-01 00:00:00')
            ->chunkById($this->dataCountNum, function ($rows) {
                $orderIds = [];
                foreach ($rows as $row) {
                    $priceTable = $row->price_table;
                    if (!empty($priceTable['sum']) && $priceTable['sum'] > 0) {
                        $orderIds[] = $row->id;
                    }
                }
                if (count($orderIds) > 0) {
                    // 去用户面板批量拿取数据
                    $queryData = [
                        'identifiers' => $orderIds,
                        'identifier_type' => OutboundOrder::class,
                    ];
                    $orderResponseData = $this->getUserPanelInvoicesData($queryData);
                    $queryData = [
                        'identifiers' => $orderIds,
                        'identifier_type' => BulkOutboundOrder::class,
                    ];
                    $bulkResponseData = $this->getUserPanelInvoicesData($queryData);
                    $responseData = $orderResponseData + $bulkResponseData;
                    foreach ($rows as $row) {
                        if (in_array($row->id, $orderIds)) {
                            // 错误已经在流程中记录
                            $this->schemeTwoProcess($row, $responseData, OutboundOrder::class);
                        }
                    }
                }
            });

        // 采用方案一 剩下的从chargeDetail中筛选
        foreach ($this->schemeTwoModelClass as $modelClass) {
            ChargeDetail::query()
                ->whereBetween('paid_at', [$startAt, $endAt])
                ->where('chargeable_type', $modelClass)
                ->chunkById($this->dataCountNum, function ($rows) use ($modelClass, $startUtcAt, $endUtcAt) {
                    $orderIds = $rows->pluck('chargeable_id')->toArray();
                    // 去用户面板批量拿取数据
                    $queryData = [
                        'identifiers' => $orderIds,
                        'identifier_type' => $modelClass,
                        'charged_start' => $startUtcAt,
                        'charged_end' => $endUtcAt
                    ];
                    $responseData = $this->getUserPanelInvoicesData($queryData);

                    // 开始循环数据
                    foreach ($rows as $row) {
                        // 统一检测， 错误在检测过程中已经处理
                        $this->schemeOneProcess($row, $responseData);
                    }
                });
        }

        // 推送错误消息
        $this->send();
    }

    /**
     * 方案二，订单逐步检测，流程统一，放在一起
     * @param object $row 订单数据
     * @param array $invoicesData 用户面板请求数据
     * @param string $classModel 类名
     */
    public function schemeTwoProcess($row, $invoicesData, $classModel): void
    {
        // 用户面板数据已经请求完毕，直接进行比对
        if (!isset($invoicesData[$row->id])) {
            // 扣费了，但是用户面板没有记录，进行错误推送
            $this->errorsMsg[] = '订单类型：' . $classModel . '；订单ID：' . $row->id . '，扣费了但是用户面板没有记录！';
        } else {
            // 正常扣费查看币种是否一致
            foreach ($invoicesData[$row->id] as $invoice) {
                if ($invoice['currency'] != $row->currency) {
                    // 币种不一致，进行错误推送
                    $this->errorsMsg[] = '订单类型：' . $classModel . '；订单ID：' . $row->id . '，订单币种和用户面板记录币种不一致！';
                }
            }
        }
        // 正常扣费，回查订单仓库，查看是否币种一致
        $currency = Warehouse::getCurrencyForWarehouseId($row->warehouse_id);
        if ($currency != $row->currency) {
            //  订单币种 和 仓库币种 不一致 进行报错
            $this->errorsMsg[] = '订单类型：' . $classModel . '；订单ID：' . $row->id . '，订单币种和仓库币种不一致！';
        }
        //包材币种验证
        $checkPackageIds = [];
        if ($classModel == OutboundOrder::class) {
            if ($row->package_id > 0) {
                $checkPackageIds[] = $row->package_id;
            }
        } else if ($classModel == BulkOutboundOrder::class) {
            $boxes = $row->deliveryBoxes();
            foreach ($boxes as $boxRow) {
                if ($boxRow->packing_material_id > 0) {
                    $checkPackageIds[] = $boxRow->packing_material_id;
                }
            }
        }
        if (!empty($checkPackageIds)) {
            if (is_null($this->allPackingMaterials)) {
                $this->allPackingMaterials = PackingMaterial::query()->get()->keyBy('id');
            }
            $checkPackageIds = array_filter(array_unique($checkPackageIds));
            foreach ($checkPackageIds as $packageId) {
                if (isset($this->allPackingMaterials[$packageId])) {
                    $packInfo = $this->allPackingMaterials[$packageId];
                    if ($currency != $packInfo->currency) {
                        //  订单币种 和 仓库币种 不一致 进行报错
                        $this->errorsMsg[] = '订单类型：' . $classModel . '；订单ID：' . $row->id . '；包材条码' . $packInfo->barcode . '，订单币种和包材币种不一致！';
                    }
                }
            }
        }
    }

    /**
     * 方案一，订单逐步检测，流程统一，放在一起
     * @param ChargeDetail $row 订单数据
     * @param array $invoicesData 用户面板请求数据
     */
    public function schemeOneProcess($row, $invoicesData): void
    {
        $returnData = $this->originalOrder($row);
        // 有错误，跳过后续检测， 错误已经记录
        if (!$returnData['state']) {
            return;
        }
        // 用户面板数据已经请求完毕，直接进行比对
        if (!isset($invoicesData[$row->chargeable_id])) {
            // 扣费了，但是用户面板没有记录，进行错误推送
            $this->errorsMsg[] = '订单类型：' . $row->chargeable_type . '；订单ID：' . $row->chargeable_id . '，扣费了但是用户面板没有记录！';
            return;
        }

        // 正常扣费查看币种是否一致
        foreach ($invoicesData[$row->chargeable_id] as $invoice) {
            if ($invoice['currency'] != $returnData['currency']) {
                // 币种不一致，进行错误推送
                $this->errorsMsg[] = '订单类型：' . $row->chargeable_type . '；订单ID：' . $row->chargeable_id . '，订单币种和用户面板记录币种不一致！';
            }
        }
        // 正常扣费，回查订单仓库，查看是否币种一致
        $currency = Warehouse::getCurrencyForWarehouseId($returnData['warehouse_id']);
        if ($currency != $returnData['currency']) {
            // 订单币种 和 仓库币种 不一致 进行报错
            $this->errorsMsg[] = '订单类型：' . $row->chargeable_type . '；订单ID：' . $row->chargeable_id . '，订单币种和仓库币种不一致！';
        }
    }

    /**
     * 请求用户面板，拿取数据，并且记录异常错误信息
     * @param $queryData
     * @return array|null
     */
    public function getUserPanelInvoicesData($queryData)
    {
        /** @var UserPanelService $userPanel */
        $userPanel = app('user_panel');
        // 转化为string 类型
        foreach ($queryData['identifiers'] as &$data) {
            $data = strval($data);
        }
        try {
            $response = $userPanel->postInvoicesListsForTransfer($queryData);
            if ($response['code'] != 200) {
                // 请求出错，记录错误，停止运行
                $this->errorsMsg[] = '订单类型：' . $queryData['identifier_type'] . '，请求用户面板出错，错误信息：' . json_encode($response['data']);
                return null;
            }

            // 整理下数据进行返回
            $collection = collect($response['data']);
            return $collection->groupBy('identifier')->toArray();
        } catch (LogicException | GuzzleException $e) {
            $this->errorsMsg[] = '订单类型：' . $queryData['identifier_type'] . '，请求用户面板出错，错误信息：' . $e->getMessage();
            return null;
        }
    }

    /**
     * 方案一回查原始订单统一为一个函数
     * @param ChargeDetail $chargeDetail
     * @return array
     */
    public function originalOrder($chargeDetail): array
    {
        $returnData = [
            'state' => false,
        ];
        switch ($chargeDetail->chargeable_type) {
            case WarehousesStorageCommodity::class:  // 小宗储位
                $warehouseStorageCommodity = WarehousesStorageCommodity::query()->find($chargeDetail->chargeable_id);
                if (!$this->dataIsNull($warehouseStorageCommodity, $chargeDetail)) {
                    break;
                }
                $returnData['warehouse_id'] = $warehouseStorageCommodity->warehouse_id;
                $returnData['currency'] = $warehouseStorageCommodity->currency;
                $returnData['state'] = true;
                break;
            case WarehouseEntry::class: // 小包头程
                $warehouseEntry = WarehouseEntry::query()->find($chargeDetail->chargeable_id);
                if (!$this->dataIsNull($warehouseEntry, $chargeDetail)) {
                    break;
                }
                $returnData['warehouse_id'] = $warehouseEntry->warehouse_id;
                $returnData['currency'] = $warehouseEntry->currency;
                $returnData['state'] = true;
                break;
            case BulkWarehouseEntry::class:  // 大宗头程
                $bulkWarehouseEntry = BulkWarehouseEntry::query()->find($chargeDetail->chargeable_id);
                if (!$this->dataIsNull($bulkWarehouseEntry, $chargeDetail)) {
                    break;
                }
                $returnData['warehouse_id'] = $bulkWarehouseEntry->warehouse_id;
                $returnData['currency'] = $bulkWarehouseEntry->currency;
                $returnData['state'] = true;
                break;
            case ReturnOrder::class:  // 退件订单
                $returnOrder = ReturnOrder::query()->find($chargeDetail->chargeable_id);
                if (!$this->dataIsNull($returnOrder, $chargeDetail)) {
                    break;
                }
                $returnData['warehouse_id'] = $returnOrder->warehouse_id;
                $returnData['currency'] = $returnOrder->currency;
                $returnData['state'] = true;
                break;
            case ReturnPlanEntry::class:  // 退件计划
                $returnPlanEntry = ReturnPlanEntry::query()->find($chargeDetail->chargeable_id);
                if (!$this->dataIsNull($returnPlanEntry, $chargeDetail)) {
                    break;
                }
                $returnData['warehouse_id'] = $returnPlanEntry->warehouse_id;
                $returnData['currency'] = $returnPlanEntry->currency;
                $returnData['state'] = true;
                break;
            case BulkStorageHistory::class: // 大宗储位
                $bulkStorageHistory = BulkStorageHistory::query()->find($chargeDetail->chargeable_id);
                if (!$this->dataIsNull($bulkStorageHistory, $chargeDetail)) {
                    break;
                }
                $storage = BulkWarehouseStorage::query()->findOrFail($bulkStorageHistory->container_id);
                $returnData['warehouse_id'] = $storage->warehouse_id;
                $returnData['currency'] = $bulkStorageHistory->currency;
                $returnData['state'] = true;
                break;
            case BulkWarehousesPutCommodityBatch::class: // 大宗 批次储位
                $bulkWarehousePutCommodityBatch = BulkWarehousesPutCommodityBatch::query()->find($chargeDetail->chargeable_id);
                if (!$this->dataIsNull($bulkWarehousePutCommodityBatch, $chargeDetail)) {
                    break;
                }
                $storageBatch = BulkWarehousesPutStorageBatch::query()->findOrFail($bulkWarehousePutCommodityBatch->parent_batch_id);
                $returnData['warehouse_id'] = $storageBatch->warehouse_id;
                $returnData['currency'] = $bulkWarehousePutCommodityBatch->currency;
                $returnData['state'] = true;
                break;
        }
        return $returnData;
    }

    /**
     * 检测方案一是否回查不到原始订单，如果为空记录错误
     * @param $data
     * @param $chargeDetail
     * @return bool
     */
    public function dataIsNull($data, $chargeDetail)
    {
        if (!isset($data)) {
            $this->errorsMsg[] = '订单类型：' . $chargeDetail->chargeable_type . '；订单ID：' . $chargeDetail->chargeable_id . '，回查不到原始订单！';
            return false;
        }
        return true;
    }

    /**
     * 根据命令行参数，推送错误到控制台，或者飞书
     * @return void
     */
    public function send(): void
    {
        if ($this->option('sendType') == 'print') {
            // 打印到屏幕上
            echo '检测系统扣费币种是否一致，检测结果：' . PHP_EOL;
            echo '---------------------------' . PHP_EOL;
            if (count($this->errorsMsg) == 0) {
                print_r('今日无事');
            } else {
                print_r(implode(PHP_EOL, $this->errorsMsg));
            }
            echo PHP_EOL;
        } else {
            // 推送飞书
            $msg = '今日无事';
            $level = Feishu::LEVEL_INFO;
            if (count($this->errorsMsg) > 0) {
                $msg = implode("\n", $this->errorsMsg);
                $level = Feishu::LEVEL_CRITICAL;
            }
            $title = "检测系统扣费币种是否一致，检测结果：" . "\n";
            $title .= "---------------------------" . "\n";
            $msg = $title . $msg;
            Feishu::sendNotifyText($msg, $level, [
                Feishu::TAG_CHARGE,
            ]);
        }
        $this->errorsMsg = [];
    }
}
