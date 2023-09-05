<?php

namespace App\Console\Commands\Ones\Currency;

use App\BulkOutboundOrder;
use App\BulkStorageHistory;
use App\BulkWarehouseEntry;
use App\BulkWarehousesPutCommodityBatch;
use App\ChargeSchedules;
use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\ChargeScheduleCreateJob;
use App\Jobs\ChargeScheduleDoChargeJob;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\Services\Charge\Schedule\ScheduleServer;
use App\Services\UserPanel\UserPanelService;
use App\Warehouse;
use App\WarehouseEntry;
use App\WarehousesStorageCommodity;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Facades\DB;

class InitCadCurrencyData extends \Illuminate\Console\Command
{
    protected $signature = 'ones:init-cad-currency-data {--warehouseId=9,12} {--see=2}';

    protected $description = '一次性脚本，加币上线之后的一系列初始化脚本';

    public string $logFilePath = '';
    public array $logContent = [];

    public array $successInfo = [];
    public array $successIds = [];
    public array $errorInfo = [];
    public array $errorIds = [];

    public function handle(): void
    {
        self::message("--------------------\n【提示】开始根据仓库查询处理未出账流水：");

        $this->logFilePath = storage_path() . '/currency_init/rebate';
        $this->successInfo = [];
        $this->successIds = [];
        $this->errorInfo = [];
        $this->errorIds = [];

        // 查找运行记录
        InitCadCurrencyData::message("【提示】开始查找是否有运行记录");
        $fileContent = InitCadCurrencyData::getRecordIdsInfo($this->logFilePath);
        if ($fileContent === null) {
            InitCadCurrencyData::message("【提示】没有查找到运行日志，此次运行为第一次运行");
        } else {
            InitCadCurrencyData::message("【提示】查找到运行日志，此次为幂等运行，会跳过已经返还过金额的订单");
            $this->logContent = $fileContent;
        }

        // 首先修改仓库ID
        $warehouseIdStr = $this->option('warehouseId');
        $warehouseIds = explode(',', $warehouseIdStr);
        foreach ($warehouseIds as $warehouseId) {
            if (empty($warehouseId)) {
                continue;
            }
            if (!in_array($warehouseId, [9, 12])) {
                InitCadCurrencyData::message("【错误提示】有意外的仓库传入：" . $warehouseId);
                return;
            }
        }

        // 仓库修改完毕之后，开始找到未出账订单，原路返回，重新根据加币币种进行扣费
        $userPanel = app('user_panel');

        foreach ($warehouseIds as $warehouseId) {
            self::message('【提示】当前处理仓库：' . $warehouseId);
            // 递归处理未出账流水，日志在递归中记录
            $this->handleNoBills($userPanel, $warehouseId);
        }
    }

    /**
     * 循环递归处理未出账订单
     * @param UserPanelService $userPanel
     * @param mixed $warehouseId
     * @param int $page
     * @return int
     * @throws LogicException
     * @throws GuzzleException
     */
    public function handleNoBills($userPanel, $warehouseId, int $page = 1): int
    {
        //  开始查找未出账的订单，将金额原路退回，修改订单币种，重新按照对应的币种来计费
        $response = $userPanel->postStatementsNoBills([
            'page' => strval($page),
            'warehouse_id' => $warehouseId,
            'direction' => 'out',
            'per_page' => strval(50),
            'currency' => Warehouse::CURRENCY_USD,
        ]);

        $see = $this->option('see');
        if (intval($see) === 1) {
            print_r($response);
            die;
        }
        // 递归结束
        if (!empty($response['testSignal']) && $page > 1) {
            return 1;
        }
        if (
            $response['code'] != 200 ||
            empty($response['data']['statements']) ||
            count($response['data']['statements']) == 0
        ) {
            self::message('【提示】当前处理仓库：' . $warehouseId . '；递归结束');
            return 1;
        }
        self::message('【提示】当前处理仓库：' . $warehouseId . '；未出账订单数据总量：' . $response['data']['total_count'] . '；当前处理页码：' . $page);

        // 开始处理数据
        $dataList = $response['data']['statements'];
        foreach ($dataList as $data) {
            $checkLogFile = storage_path() . '/currency_init/check.log';
            if (!file_exists($checkLogFile)) {
                file_put_contents($checkLogFile, json_encode([]));
            }
            $checkLogFileContent = json_decode(file_get_contents($checkLogFile), true);

            // 查找到对应的订单，修改货币类型，重新扣费，
            $className = $data['identifier_type'];
            $orderId = $data['identifier'];
            $statementId = $data['statement']['statement_id'];
            $mate = [
                'originInvoices' => $data
            ];
            $startAt = now();

            $checkLogFileTempContent = [
                'statement_id' => $statementId,
                'order_id' => $orderId,
                'order_type' => $className,
                'start_at' => $startAt,
            ];

            // 查看是否运行过此订单，如果运行过则不能重复运行，保证脚本幂等性
            if (!empty($this->logContent['ids']) && count($this->logContent['ids']) > 0) {
                foreach ($this->logContent['ids'] as $logIds) {
                    $type = $logIds['type'];
                    $id = $logIds['id'];
                    if ($className == $type && $orderId == $id) {
                        $messageMsg = '【提示】【跳过处理】订单，订单类型：' . $type . '；订单id：' . $id;
                        self::message($messageMsg);
                        $this->successInfo[] = $messageMsg;
                        $this->successIds[] = [
                            'type' => $className,
                            'id' => $orderId,
                            'mate' => $mate,
                        ];
                        continue 2;
                    }
                }
            }

            DB::transaction(function () use ($className, $orderId, $data, $mate, $checkLogFile, $checkLogFileContent, $checkLogFileTempContent) {
                $queryOrder = $this->classFinder($className, $orderId, $data);
                // 未查找到对应的查询实例，跳过，错误已经记录
                if (null != $queryOrder) {
                    // 修改订单币种
                    $this->updateOrderCurrency($queryOrder);
                    // 订单重新扣费
                    $endAt = $this->orderRestCharge($queryOrder, $mate);

                    // 记录最后运行时间
                    if (!empty($endAt)) {
                        $checkLogFileTempContent['end_at'] = $endAt;
                        $checkLogFileContent[] = $checkLogFileTempContent;
                        file_put_contents($checkLogFile, json_encode($checkLogFileContent));
                    }
                }
            });
        }

        // 继续递归拿取下一页数据
        $page++;
        return $this->handleNoBills($userPanel, $warehouseId, $page);
    }

    /**
     * 订单重新扣费
     */
    public function orderRestCharge($order, $mate)
    {
        $order->refresh();
        switch (get_class($order)) {
            case WarehouseEntry::class: // 头程订单重新扣费
                self::message('【重新扣费】【头程订单】id：' . $order->id . '，开始重新扣费');
                try {
                    $order->setChargeType(WarehouseEntry::CHARGE_UNLOADING);
                    $manager = $order->getChargeManager();
                    $manager->setMeta(['warehouse_id' => $order->warehouse_id]);
                    $manager->doCharge(null, true);
                    $messageMsg = '【重新扣费】【头程订单】id：' . $order->id . '，重新扣费完成';
                    self::message($messageMsg);
                    $this->successInfo[] = $messageMsg;
                    $this->successIds[] = [
                        'type' => WarehouseEntry::class,
                        'id' => $order->id,
                        'mate' => $mate,
                    ];
                    // 每次记录之后都进行覆写，以免错误中断
                    $this->saveRefreshLogData();
                } catch (\Throwable $e) {
                    $messageMsg = '【严重错误】【重新扣费】【头程订单】id：' . $order->id . '；扣费失败，错误：' . $e->getMessage();
                    self::message($messageMsg, 'error');
                    $this->errorInfo[] = $messageMsg;
                    $this->errorIds[] = [
                        'type' => WarehouseEntry::class,
                        'id' => $order->id,
                    ];
                    // 每次记录之后都进行覆写，以免错误中断
                    $this->saveRefreshLogData();
                    return null;
                }
                break;
            case BulkWarehouseEntry::class: // 大宗头程入库单
                self::message('【重新扣费】【大宗头程订单】id：' . $order->id . '，开始重新扣费');
                try {
                    $order->setChargeType(BulkWarehouseEntry::CHARGE_UNLOADING);
                    $manager = $order->getChargeManager();
                    $manager->setMeta(['warehouse_id' => $order->warehouse_id,]);
                    $manager->doCharge(null, true);
                    $messageMsg = '【重新扣费】【大宗头程订单】id：' . $order->id . '，重新扣费完成';
                    self::message($messageMsg);
                    $this->successInfo[] = $messageMsg;
                    $this->successIds[] = [
                        'type' => BulkWarehouseEntry::class,
                        'id' => $order->id,
                        'mate' => $mate,
                    ];
                    // 每次记录之后都进行覆写，以免错误中断
                    $this->saveRefreshLogData();
                } catch (\Throwable $e) {
                    $messageMsg = '【严重错误】【重新扣费】【大宗头程订单】id：' . $order->id . '；扣费失败，错误：' . $e->getMessage();
                    self::message($messageMsg, 'error');
                    $this->errorInfo[] = $messageMsg;
                    $this->errorIds[] = [
                        'type' => BulkWarehouseEntry::class,
                        'id' => $order->id,
                    ];
                    // 每次记录之后都进行覆写，以免错误中断
                    $this->saveRefreshLogData();
                    return null;
                }
                break;
            case ReturnOrder::class: // 退件订单
                self::message('【重新扣费】【退件订单】id：' . $order->id . '，开始重新扣费');
                try {
                    // 计费以及扣费
                    // 自定义渠道订单暂不用扣费
                    if ($order->isUserDefinedChannelOrder()) {
                        self::message('【重新扣费】【退件订单】id：' . $order->id . '，自定义渠道订单暂不用扣费，扣费结束');
                        return;
                    }
                    if (!isset($this->priceTable['sum'])) {
                        self::message('【重新扣费】【退件订单】id：' . $order->id . '，订单无法计算价格，priceTable["sum"] 不存在，扣费结束');
                        return;
                    }
                    // 阿里订单先不生成计费
                    if ($order->source != ReturnOrder::SOURCE_ALI) {
                        // 保存价格表
                        $order->savePriceTable();

                        // 计费以及扣费
                        $chargeManager = $order->getChargeManager();
                        $chargeManager->setMeta(['warehouse_id' => $order->warehouse_id,]);
                        $chargeManager->doCharge(null, true);
                    }
                    $messageMsg = '【重新扣费】【退件订单】id：' . $order->id . '，重新扣费完成';
                    self::message($messageMsg);
                    $this->successInfo[] = $messageMsg;
                    $this->successIds[] = [
                        'type' => ReturnOrder::class,
                        'id' => $order->id,
                        'mate' => $mate,
                    ];
                    // 每次记录之后都进行覆写，以免错误中断
                    $this->saveRefreshLogData();
                } catch (\Throwable $e) {
                    $messageMsg = '【严重错误】【重新扣费】【退件订单】id：' . $order->id . '；扣费失败，错误：' . $e->getMessage();
                    self::message($messageMsg, 'error');
                    $this->errorInfo[] = $messageMsg;
                    $this->errorIds[] = [
                        'type' => ReturnOrder::class,
                        'id' => $order->id,
                    ];
                    // 每次记录之后都进行覆写，以免错误中断
                    $this->saveRefreshLogData();
                    return null;
                }
                break;
            case OutboundOrder::class:  // 小包出库单
                self::message('【重新扣费】【小包出库单】id：' . $order->id . '，开始重新扣费');
                try {
                    // 由于这里要强行扣费，所以要在这里重新实现一遍扣费逻辑
                    $order->savePriceTable();
                    $chargeManager = $order->getChargeManager();
                    $chargeManager->setMeta(['warehouse_id' => $order->warehouse_id,]);
                    $chargeManager->doCharge(null, true);
                    // 保存计费属性
                    $meta = $chargeManager->meta();
                    if (isset($meta['charged_meta'])) {
                        $order->saveChargedMeta($meta['charged_meta']);
                    }
                    $messageMsg = '【重新扣费】【小包出库单】id：' . $order->id . '，重新扣费完成';
                    self::message($messageMsg);
                    $this->successInfo[] = $messageMsg;
                    $this->successIds[] = [
                        'type' => OutboundOrder::class,
                        'id' => $order->id,
                        'mate' => $mate,
                    ];
                    // 每次记录之后都进行覆写，以免错误中断
                    $this->saveRefreshLogData();
                } catch (\Throwable $e) {
                    $messageMsg = '【严重错误】【重新扣费】【小包出库单】id：' . $order->id . '；扣费失败，错误：' . $e->getMessage();
                    self::message($messageMsg, 'error');
                    $this->errorInfo[] = $messageMsg;
                    $this->errorIds[] = [
                        'type' => OutboundOrder::class,
                        'id' => $order->id,
                    ];
                    // 每次记录之后都进行覆写，以免错误中断
                    $this->saveRefreshLogData();
                    return null;
                }
                break;
            case BulkOutboundOrder::class:
                self::message('【重新扣费】【大宗出库单】id：' . $order->id . '，开始重新扣费');
                try {
                    if (!isset($order->priceTable['sum'])) {
                        self::message('【重新扣费】【大宗出库单】id：' . $order->id . '，订单无法计算价格，priceTable["sum"] 不存在，扣费结束');
                        return;
                    }
                    // 保存计价
                    $order->price_table = $order->getPriceTable();
                    $order->save();
                    // 开始扣费
                    $chargeManager = $order->getChargeManager();
                    $chargeManager->setMeta(['warehouse_id' => $order->warehouse_id,]);
                    if ($chargeManager->validate()) {
                        $chargeManager->doCharge(null, true);
                    }
                    $messageMsg = '【重新扣费】【大宗出库单】id：' . $order->id . '，重新扣费完成';
                    self::message($messageMsg);
                    $this->successInfo[] = $messageMsg;
                    $this->successIds[] = [
                        'type' => BulkOutboundOrder::class,
                        'id' => $order->id,
                        'mate' => $mate,
                    ];
                    // 每次记录之后都进行覆写，以免错误中断
                    $this->saveRefreshLogData();
                } catch (\Throwable $e) {
                    $messageMsg = '【严重错误】【重新扣费】【大宗出库单】id：' . $order->id . '；扣费失败，错误：' . $e->getMessage();
                    self::message($messageMsg, 'error');
                    $this->errorInfo[] = $messageMsg;
                    $this->errorIds[] = [
                        'type' => BulkOutboundOrder::class,
                        'id' => $order->id,
                    ];
                    // 每次记录之后都进行覆写，以免错误中断
                    $this->saveRefreshLogData();
                    return null;
                }
                break;
            case ReturnPlanEntry::class:
                self::message('【重新扣费】【退件计划】id：' . $order->id . '，开始重新扣费');
                try {
                    $order->savePriceTable();
                    // 计费以及扣费
                    $chargeManager = $order->getChargeManager();
                    $chargeManager->setMeta([
                        'warehouse_id' => $order->warehouse_id,
                        'is_inbound_first' => $order->is_inbound_first,
                    ]);
                    $chargeManager->doCharge(null, true);
                    $messageMsg = '【重新扣费】【退件计划】id：' . $order->id . '，重新扣费完成';
                    self::message($messageMsg);
                    $this->successInfo[] = $messageMsg;
                    $this->successIds[] = [
                        'type' => ReturnPlanEntry::class,
                        'id' => $order->id,
                        'mate' => $mate,
                    ];
                    // 每次记录之后都进行覆写，以免错误中断
                    $this->saveRefreshLogData();
                } catch (\Throwable $e) {
                    $messageMsg = '【严重错误】【重新扣费】【退件计划】id：' . $order->id . '；扣费失败，错误：' . $e->getMessage();
                    self::message($messageMsg, 'error');
                    $this->errorInfo[] = $messageMsg;
                    $this->errorIds[] = [
                        'type' => ReturnPlanEntry::class,
                        'id' => $order->id,
                    ];
                    // 每次记录之后都进行覆写，以免错误中断
                    $this->saveRefreshLogData();
                    return null;
                }
                break;
            case WarehousesStorageCommodity::class:
                self::message('【重新扣费】【小包库存】id：' . $order->id . '，开始重新扣费');
                try {
                    sleep(3);

                    /**
                     * @psalm-suppress ImplicitToStringCast
                     */
                    $order->last_paid_at = now()->addDays(-1);
                    /**
                     * @psalm-suppress ImplicitToStringCast
                     */
                    $order->last_executed_at = now()->addDays(-1);
                    $order->save();

                    $chargeSchedules = ChargeSchedules::query()->orderBy('id', 'desc')
                        ->where('type', 'commodity_storage')
                        ->where('type_id', $order->id)
                        ->where('schedule_symbol', now()->format('Y-m-d'))
                        ->first();
                    // 如果为空 直接执行队列，否则进行等待， 等待状态变更在重新运行
                    if (empty($chargeSchedules)) {
                        $toDoCharge = false;
                        $schedule = ScheduleServer::getExistedSchedule(ScheduleServer::TYPE_COMMODITY_STORAGE, $order, now()->format('Y-m-d'));
                        if (!$schedule) {
                            ScheduleServer::makeNewSchedule(ScheduleServer::TYPE_COMMODITY_STORAGE, $order, now()->format('Y-m-d'));
                            $toDoCharge = true;
                        } elseif (ChargeSchedules::STATUS_PLANNED === $schedule->status) {
                            $toDoCharge = true;
                        }

                        if ($toDoCharge) {
                            //在新job里面扣费
                            $server = ScheduleServer::makeFromExistedSchedule(ScheduleServer::TYPE_COMMODITY_STORAGE, $order, now()->format('Y-m-d'));
                            $server->doCharge();
                        }
//                        ChargeScheduleCreateJob::dispatch(ScheduleServer::TYPE_COMMODITY_STORAGE, $order, now()->format('Y-m-d'), true)->onQueue('charge_schedule_make1');
                    } else {
                        while (true) {
                            $chargeSchedules = ChargeSchedules::query()->orderBy('id', 'desc')
                                ->where('type', 'commodity_storage')
                                ->where('type_id', $order->id)
                                ->where('schedule_symbol', now()->format('Y-m-d'))
                                ->first();

                            if ($chargeSchedules->status == ChargeSchedules::STATUS_CHARGED) {
                                $chargeSchedules->status = ChargeSchedules::STATUS_PLANNED;
                                $chargeSchedules->save();

                                $toDoCharge = false;
                                $schedule = ScheduleServer::getExistedSchedule(ScheduleServer::TYPE_COMMODITY_STORAGE, $order, now()->format('Y-m-d'));
                                if (!$schedule) {
                                    ScheduleServer::makeNewSchedule(ScheduleServer::TYPE_COMMODITY_STORAGE, $order, now()->format('Y-m-d'));
                                    $toDoCharge = true;
                                } elseif (ChargeSchedules::STATUS_PLANNED === $schedule->status) {
                                    $toDoCharge = true;
                                }

                                if ($toDoCharge) {
                                    //在新job里面扣费
                                    $server = ScheduleServer::makeFromExistedSchedule(ScheduleServer::TYPE_COMMODITY_STORAGE, $order, now()->format('Y-m-d'));
                                    $server->doCharge();
                                }
//                                ChargeScheduleCreateJob::dispatch(ScheduleServer::TYPE_COMMODITY_STORAGE, $order, now()->format('Y-m-d'), true)->onQueue('charge_schedule_make1');
                                break;
                            }
                            sleep(1);
                        }
                    }

//                    $chargeSchedules = ChargeSchedules::query()->orderBy('id', 'desc')
//                        ->where('type', 'commodity_storage')
//                        ->where('type_id', $order->id)
//                        ->first();
//                    $chargeSchedules->status = ChargeSchedules::STATUS_PLANNED;
//                    $chargeSchedules->save();
//
//                    ChargeScheduleCreateJob::dispatch(ScheduleServer::TYPE_COMMODITY_STORAGE, $order, now()->format('Y-m-d'), true)->onQueue('charge_schedule_make1');
                    $messageMsg = '【重新扣费】【小包库存】id：' . $order->id . '，重新扣费完成';
                    self::message($messageMsg);
                    $this->successInfo[] = $messageMsg;
                    $this->successIds[] = [
                        'type' => WarehousesStorageCommodity::class,
                        'id' => $order->id,
                        'mate' => $mate,
                    ];
                    // 每次记录之后都进行覆写，以免错误中断
                    $this->saveRefreshLogData();
                } catch (\Throwable $e) {
                    $messageMsg = '【严重错误】【重新扣费】【小包库存】id：' . $order->id . '；扣费失败，错误：' . $e->getMessage();
                    self::message($messageMsg, 'error');
                    $this->errorInfo[] = $messageMsg;
                    $this->errorIds[] = [
                        'type' => WarehousesStorageCommodity::class,
                        'id' => $order->id,
                    ];
                    // 每次记录之后都进行覆写，以免错误中断
                    $this->saveRefreshLogData();
                    return null;
                }
                break;
            case BulkWarehousesPutCommodityBatch::class:
                self::message('【重新扣费】【大宗储位，批次】id：' . $order->id . '，开始重新扣费');
                try {
//                    $toDoCharge = false;
//                    $schedule = ScheduleServer::getExistedSchedule(ScheduleServer::TYPE_BULK_PUT_COMMODITY_BATCH, $order, now()->format('Y-m-d'));

                    // 找到对应boxItem修改执行时间
//                    $bulkWarehousePutStorageBath = BulkWarehousesPutStorageBatch::query()->find($order->parent_batch_id);
//
//                    $bulkStorageBoxItem = BulkStorageBoxItem::query()->where('storage_batch_id', $bulkWarehousePutStorageBath->id)->first();
//                    $bulkStorageBoxItem->last_paid_at = now()->addDays(-1);
//                    $bulkStorageBoxItem->last_executed_at = now()->addDays(-1);
//                    $bulkStorageBoxItem->save();
                    sleep(3);
                    $chargeSchedules = ChargeSchedules::query()->orderBy('id', 'desc')
                        ->where('type', 'bulk_put_commodity_batch')
                        ->where('type_id', $order->id)
                        ->where('schedule_symbol', now()->format('Y-m-d'))
                        ->first();
                    // 如果为空 直接执行队列，否则进行等待， 等待状态变更在重新运行
                    if (empty($chargeSchedules)) {
                        $toDoCharge = false;
                        $schedule = ScheduleServer::getExistedSchedule(ScheduleServer::TYPE_BULK_PUT_COMMODITY_BATCH, $order, now()->format('Y-m-d'));
                        if (!$schedule) {
                            ScheduleServer::makeNewSchedule(ScheduleServer::TYPE_BULK_PUT_COMMODITY_BATCH, $order, now()->format('Y-m-d'));
                            $toDoCharge = true;
                        } elseif (ChargeSchedules::STATUS_PLANNED === $schedule->status) {
                            $toDoCharge = true;
                        }

                        if ($toDoCharge) {
                            //在新job里面扣费
                            $server = ScheduleServer::makeFromExistedSchedule(ScheduleServer::TYPE_BULK_PUT_COMMODITY_BATCH, $order, now()->format('Y-m-d'));
                            $server->doCharge();
                        }

//                        ChargeScheduleCreateJob::dispatch(ScheduleServer::TYPE_BULK_PUT_COMMODITY_BATCH, $order, now()->format('Y-m-d'), true)->onQueue('charge_schedule_make1');
                    } else {
                        while (true) {
                            $chargeSchedules = ChargeSchedules::query()->orderBy('id', 'desc')
                                ->where('type', 'bulk_put_commodity_batch')
                                ->where('type_id', $order->id)
                                ->where('schedule_symbol', now()->format('Y-m-d'))
                                ->first();

                            if ($chargeSchedules->status == ChargeSchedules::STATUS_CHARGED) {
                                $chargeSchedules->status = ChargeSchedules::STATUS_PLANNED;
                                $chargeSchedules->save();

                                $toDoCharge = false;
                                $schedule = ScheduleServer::getExistedSchedule(ScheduleServer::TYPE_BULK_PUT_COMMODITY_BATCH, $order, now()->format('Y-m-d'));
                                if (!$schedule) {
                                    ScheduleServer::makeNewSchedule(ScheduleServer::TYPE_BULK_PUT_COMMODITY_BATCH, $order, now()->format('Y-m-d'));
                                    $toDoCharge = true;
                                } elseif (ChargeSchedules::STATUS_PLANNED === $schedule->status) {
                                    $toDoCharge = true;
                                }

                                if ($toDoCharge) {
                                    //在新job里面扣费
                                    $server = ScheduleServer::makeFromExistedSchedule(ScheduleServer::TYPE_BULK_PUT_COMMODITY_BATCH, $order, now()->format('Y-m-d'));
                                    $server->doCharge();
                                }
//                                ChargeScheduleCreateJob::dispatch(ScheduleServer::TYPE_BULK_PUT_COMMODITY_BATCH, $order, now()->format('Y-m-d'), true)->onQueue('charge_schedule_make1');
                                break;
                            }
                            sleep(1);
                        }
                    }

//                    $chargeManager = new BulkPutCommodityBatchManager($order);
//                    $chargeManager->setChargeTerm(ChargeManager::CHARGE_TERM_PERIODICALLY);
//                    $chargeManager->setMeta(['warehouse_id' => $bulkWarehousePutStorageBath->warehouse_id]);
//                    $server = ScheduleServer::makeFromExistedSchedule('bulk_put_commodity_batch', $order, now()->format('Y-m-d'));
//                    $chargeManager->setScheduleService($server);
//                    $chargeManager->bindSchedule();
//
//                    $chargeManager->doCharge(ChargeManager::CHARGE_TERM_PERIODICALLY);
                    $messageMsg = '【重新扣费】【大宗储位，批次】id：' . $order->id . '，重新扣费完成';
                    self::message($messageMsg);
                    $this->successInfo[] = $messageMsg;
                    $this->successIds[] = [
                        'type' => BulkWarehousesPutCommodityBatch::class,
                        'id' => $order->id,
                        'mate' => $mate,
                    ];
                    // 每次记录之后都进行覆写，以免错误中断
                    $this->saveRefreshLogData();
                } catch (\Throwable $e) {
                    $messageMsg = '【严重错误】【重新扣费】【大宗储位，批次】id：' . $order->id . '；扣费失败，错误：' . $e->getMessage();
                    self::message($messageMsg, 'error');
                    $this->errorInfo[] = $messageMsg;
                    $this->errorIds[] = [
                        'type' => BulkWarehousesPutCommodityBatch::class,
                        'id' => $order->id,
                    ];
                    // 每次记录之后都进行覆写，以免错误中断
                    $this->saveRefreshLogData();
                    return null;
                }
                break;
            case BulkStorageHistory::class:
                self::message('【重新扣费】【大宗储位，转运】id：' . $order->id . '，开始重新扣费');
                try {
                    sleep(3);

                    /**
                     * @psalm-suppress ImplicitToStringCast
                     */
                    $order->last_paid_at = now()->addDays(-1);
                    /**
                     * @psalm-suppress ImplicitToStringCast
                     */
                    $order->last_executed_at = now()->addDays(-1);
                    $order->save();

                    $chargeSchedules = ChargeSchedules::query()->orderBy('id', 'desc')
                        ->where('type', 'bulk_transport_storage_history')
                        ->where('type_id', $order->id)
                        ->where('schedule_symbol', now()->format('Y-m-d'))
                        ->first();
                    // 如果为空 直接执行队列，否则进行等待， 等待状态变更在重新运行
                    if (empty($chargeSchedules)) {
                        $toDoCharge = false;
                        $schedule = ScheduleServer::getExistedSchedule(ScheduleServer::TYPE_BULK_TRANSPORT_STORAGE_HISTORY, $order, now()->format('Y-m-d'));
                        if (!$schedule) {
                            ScheduleServer::makeNewSchedule(ScheduleServer::TYPE_BULK_TRANSPORT_STORAGE_HISTORY, $order, now()->format('Y-m-d'));
                            $toDoCharge = true;
                        } elseif (ChargeSchedules::STATUS_PLANNED === $schedule->status) {
                            $toDoCharge = true;
                        }

                        if ($toDoCharge) {
                            //在新job里面扣费
                            $server = ScheduleServer::makeFromExistedSchedule(ScheduleServer::TYPE_BULK_TRANSPORT_STORAGE_HISTORY, $order, now()->format('Y-m-d'));
                            $server->doCharge();
                        }

//                        ChargeScheduleCreateJob::dispatch(ScheduleServer::TYPE_BULK_TRANSPORT_STORAGE_HISTORY, $order, now()->format('Y-m-d'), true)->onQueue('charge_schedule_make1');
                    } else {
                        while (true) {
                            $chargeSchedules = ChargeSchedules::query()->orderBy('id', 'desc')
                                ->where('type', 'bulk_transport_storage_history')
                                ->where('type_id', $order->id)
                                ->where('schedule_symbol', now()->format('Y-m-d'))
                                ->first();

                            if ($chargeSchedules->status == ChargeSchedules::STATUS_CHARGED) {
                                $chargeSchedules->status = ChargeSchedules::STATUS_PLANNED;
                                $chargeSchedules->save();

                                $toDoCharge = false;
                                $schedule = ScheduleServer::getExistedSchedule(ScheduleServer::TYPE_BULK_TRANSPORT_STORAGE_HISTORY, $order, now()->format('Y-m-d'));
                                if (!$schedule) {
                                    ScheduleServer::makeNewSchedule(ScheduleServer::TYPE_BULK_TRANSPORT_STORAGE_HISTORY, $order, now()->format('Y-m-d'));
                                    $toDoCharge = true;
                                } elseif (ChargeSchedules::STATUS_PLANNED === $schedule->status) {
                                    $toDoCharge = true;
                                }

                                if ($toDoCharge) {
                                    //在新job里面扣费
                                    $server = ScheduleServer::makeFromExistedSchedule(ScheduleServer::TYPE_BULK_TRANSPORT_STORAGE_HISTORY, $order, now()->format('Y-m-d'));
                                    $server->doCharge();
                                }

//                                ChargeScheduleCreateJob::dispatch(ScheduleServer::TYPE_BULK_TRANSPORT_STORAGE_HISTORY, $order, now()->format('Y-m-d'), true)->onQueue('charge_schedule_make1');
                                break;
                            }
                            sleep(1);
                        }
                    }

//                    $chargeSchedules = ChargeSchedules::query()->orderBy('id', 'desc')
//                        ->where('type', 'bulk_transport_storage_history')
//                        ->where('type_id', $order->id)
//                        ->first();
//                    $chargeSchedules->status = ChargeSchedules::STATUS_PLANNED;
//                    $chargeSchedules->save();
//
//                    ChargeScheduleCreateJob::dispatch(ScheduleServer::TYPE_BULK_TRANSPORT_STORAGE_HISTORY, $order, now()->format('Y-m-d'), true)->onQueue('charge_schedule_make1');
                    $messageMsg = '【重新扣费】【大宗储位，转运】id：' . $order->id . '，扣费完成';
                    self::message($messageMsg);
                    $this->successInfo[] = $messageMsg;
                    $this->successIds[] = [
                        'type' => BulkStorageHistory::class,
                        'id' => $order->id,
                        'mate' => $mate,
                    ];
                    // 每次记录之后都进行覆写，以免错误中断
                    $this->saveRefreshLogData();
                } catch (\Throwable $e) {
                    $messageMsg = '【严重错误】【重新扣费】【大宗储位，转运】id：' . $order->id . '；扣费失败，错误：' . $e->getMessage();
                    self::message($messageMsg, 'error');
                    $this->errorInfo[] = $messageMsg;
                    $this->errorIds[] = [
                        'type' => BulkStorageHistory::class,
                        'id' => $order->id,
                    ];
                    // 每次记录之后都进行覆写，以免错误中断
                    $this->saveRefreshLogData();
                    return null;
                }
                break;
        }

        return now();
    }

    /**
     * 修改对应订单的币种字段
     * @param $order
     * @return void
     * @throws LogicException
     */
    public function updateOrderCurrency($order): void
    {
        try {
            switch (get_class($order)) {
                case ReturnPlanEntry::class:  // 退件计划
                case BulkOutboundOrder::class:  // 大宗出库单
                case ReturnOrder::class:  // 退件订单
                case OutboundOrder::class:  // 小包出库订单
                case BulkWarehouseEntry::class:  // 大宗头程入库单
                case WarehouseEntry::class:  // 头程入库单
                case BulkWarehousesPutCommodityBatch::class: // 大宗的批次储位
                case WarehousesStorageCommodity::class: // 小包储位
                case BulkStorageHistory::class: // 大宗储位
                    self::message('【订单修改币种】订单类型：' . get_class($order) . '；订单id：' . $order->id . '；订单原本币种：' . $order->currency);
                    // 备份订单数据
                    self::backupsOrderData($order);
                    $order->currency = Warehouse::CURRENCY_CAD;
                    $order->save();
                    break;
            }
        } catch (\Throwable $e) {
            self::message('【严重错误】【订单修改币种】订单类型：' . get_class($order) . '；订单id：' . $order->id . '；订单原本币种：' . $order->currency);
            self::message('【严重错误】【错误信息】：' . $e->getMessage());
            // 直接抛出错误，运行到此，之前运行成功的都有订单记录
            throw new LogicException('【严重错误】【订单修改币种】订单类型：' . get_class($order) . '；订单id：' . $order->id . '；订单原本币种：' . $order->currency . '；错误：' . $e->getMessage());
        }
    }

    /**
     * 简易的一个类的查找器
     * @param $className
     * @param $orderId
     * @param $responseData
     */
    public function classFinder($className, $orderId, $responseData)
    {
        $classList = [
            WarehouseEntry::class => WarehouseEntry::query()->lockForUpdate()->find($orderId),
            BulkWarehouseEntry::class => BulkWarehouseEntry::query()->lockForUpdate()->find($orderId),
            ReturnOrder::class => ReturnOrder::query()->lockForUpdate()->find($orderId),
            OutboundOrder::class => OutboundOrder::query()->lockForUpdate()->find($orderId),
            BulkOutboundOrder::class => BulkOutboundOrder::query()->lockForUpdate()->find($orderId),
            ReturnPlanEntry::class => ReturnPlanEntry::query()->lockForUpdate()->find($orderId),
            WarehousesStorageCommodity::class => WarehousesStorageCommodity::query()->lockForUpdate()->find($orderId),
            BulkWarehousesPutCommodityBatch::class => BulkWarehousesPutCommodityBatch::query()->lockForUpdate()->find($orderId),
            BulkStorageHistory::class => BulkStorageHistory::query()->lockForUpdate()->find($orderId),
        ];

        if (!in_array($className, array_keys($classList))) {
            self::message('【错误】' . $className . '未查找到对应类的查询实例！' . '数据原貌：' . json_encode($responseData), 'error');
            return null;
        }

        return $classList[$className];
    }

    /**
     * 保存刷新日志数据
     * @return void
     */
    public function saveRefreshLogData(): void
    {
        InitCadCurrencyData::recordIdsInfo(
            $this->logFilePath,
            ['info' => $this->successInfo, 'ids' => $this->successIds]
        );

        InitCadCurrencyData::recordIdsInfo(
            $this->logFilePath,
            ['info' => $this->errorInfo, 'ids' => $this->errorIds],
            'error'
        );
    }

    /**
     * 输出当前节点语句，另外记录日志
     * @param string $message
     * @param string $level info，error 分开记录日志
     * @return void
     */
    public static function message($message, $level = 'info'): void
    {
        print_r($message . PHP_EOL);
        // TODO 此处额外在加上日志记录，info 和 error分开记录
        if ($level == 'error') {
            Helper::writeLog('init-cad-error', $message);
        } else {
            Helper::writeLog('init-cad-info', $message);
        }
    }

    /**
     * 记录详细的数据 以及id
     * @param $filePath
     * @param $data
     * @param $level
     * @return void
     */
    public static function recordIdsInfo($filePath, $data, $level = 'success'): void
    {
        // 查看路径是否存在，如果不存在则创建目录
        if (!file_exists($filePath)) {
            mkdir($filePath, 0777, true);
        }

        file_put_contents($filePath . '/' . $level . '.log', json_encode($data));
    }

    /**
     * 查找运行日志
     */
    public static function getRecordIdsInfo($filePath, $level = 'success')
    {
        $fileName = $filePath . '/' . $level . '.log';
        if (file_exists($fileName)) {
            $fileContent = file_get_contents($fileName);
            return json_decode($fileContent, true);
        }
        return null;
    }

    /**
     * 备份修改到的数据文件
     * @param $order
     * @return void
     */
    public static function backupsOrderData($order)
    {
        $className = get_class($order);
        $orderData = $order->getAttributes();

        $filePath = storage_path() . '/currency_init/backup';
        $fileName = $filePath . '/backup.log';
        if (!file_exists($filePath)) {
            mkdir($filePath, 0777, true);
        }
        $fileContent = [];
        if (file_exists($fileName)) {
            $fileContent = json_decode(file_get_contents($fileName));
        }

        $fileContent[] = [
            'type' => $className,
            'id' => $order->id,
            'orderData' => $orderData
        ];

        file_put_contents($fileName, json_encode($fileContent));
    }
}
