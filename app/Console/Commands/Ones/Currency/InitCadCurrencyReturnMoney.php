<?php

namespace App\Console\Commands\Ones\Currency;

use App\BulkOutboundOrder;
use App\BulkStorageHistory;
use App\BulkWarehouseEntry;
use App\BulkWarehousesPutCommodityBatch;
use App\ChargeDetail;
use App\Exceptions\LogicException;
use App\Jobs\ChargeScheduleCreateJob;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\Services\Charge\Manager\CommodityStorageManager;
use App\Services\Charge\Schedule\ScheduleCommodityStorage;
use App\Services\Charge\Schedule\ScheduleServer;
use App\Services\UserPanel\UserPanelService;
use App\Warehouse;
use App\WarehouseEntry;
use App\WarehousesStorageCommodity;
use GuzzleHttp\Exception\GuzzleException;
use PHPShopify\Collect;

class InitCadCurrencyReturnMoney extends \Illuminate\Console\Command
{
    protected $signature = 'ones:init-cad-currency-return-money {--warehouseId=9,12}';

    protected $description = '一次性脚本，加币上线之后返回加币仓库用户余额';

    public string $logFilePath = '';
    public array $logContent = [];

    public array $successInfo = [];
    public array $successIds = [];
    public array $errorInfo = [];
    public array $errorIds = [];

    public function handle(): void
    {
        $this->logFilePath = storage_path() . '/currency_init/return_money';
        $this->successInfo = [];
        $this->successIds = [];
        $this->errorInfo = [];
        $this->errorIds = [];

        // 首先获取仓库ID
        $warehouseIdStr = $this->option('warehouseId');
        $warehouseIds = explode(',', $warehouseIdStr);

        // 仓库修改完毕之后，开始找到未出账订单，原路返回，重新根据加币币种进行扣费
        $userPanel = app('user_panel');

        InitCadCurrencyData::message("--------------------\n【提示】开始根据仓库查询处理返还未出账流水：");
        InitCadCurrencyData::message("【提示】开始查找是否有运行记录");
        $fileContent = InitCadCurrencyData::getRecordIdsInfo($this->logFilePath);
        if ($fileContent === null) {
            InitCadCurrencyData::message("【提示】没有查找到运行日志，此次运行为第一次运行");
        } else {
            InitCadCurrencyData::message("【提示】查找到运行日志，此次为幂等运行，会跳过已经返还过金额的订单");
            $this->logContent = $fileContent;
        }

        foreach ($warehouseIds as $warehouseId) {
            InitCadCurrencyData::message('【提示】当前处理仓库：' . $warehouseId);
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

        // 递归结束
        if (!empty($response['testSignal']) && $page > 1) {
            return 1;
        }
        if (
            $response['code'] != 200 ||
            empty($response['data']['statements']) ||
            count($response['data']['statements']) == 0
        ) {
            return 1;
        }
        InitCadCurrencyData::message('【提示】【金额返还】当前处理仓库：' . $warehouseId . '；未出账订单数据总量：' . $response['data']['total_count'] . '；当前处理页码：' . $page);

        // 开始处理数据
        $dataList = $response['data']['statements'];
        foreach ($dataList as $data) {
            $createAt = $data['createdAt'];
            try {
                // 1. 将对应余额回退到用户钱包
                $userId = $data['user_id'];
                $amount = $data['plan_amount'];
                $currency = $data['currency'];
                $className = $data['identifier_type'];
                $orderId = $data['identifier'];
                $mate = [
                    'originInvoices' => $data
                ];
                $remark = '[' . now()->format('Y-m-d') . ']加币计费正式上线，返还之前[' . $data['statement']['statement_id'] . ']所扣美元[' . $amount . ']';
                // 查看是否有运行日志
                if (!empty($this->logContent['ids']) && count($this->logContent['ids']) > 0) {
                    // 如果运行日志存在，那么查看是当前是否已经运行过了
                    foreach ($this->logContent['ids'] as $logIds) {
                        $type = $logIds['type'];
                        $id = $logIds['id'];
                        if ($className == $type && $orderId == $id && $logIds['mate']['originInvoices']['createdAt'] == $createAt) {
                            $messageMsg = '【提示】【跳过处理】订单，订单类型：' . $type . '；订单id：' . $id;
                            InitCadCurrencyData::message($messageMsg);
                            $this->successInfo[] = $messageMsg;
                            $this->successIds[] = [
                                'type' => $className,
                                'id' => $orderId,
                                'mate' => $mate,
                            ];
                            continue 2;
                        }
                    }
//                    $collectLogContent = collect($this->logContent['ids']);
//                    $classNames = $collectLogContent->pluck('type')->toArray();
//                    $ids = $collectLogContent->pluck('id')->toArray();
//                    if (in_array($orderId, $ids) && in_array($className, $classNames)) {
//                        $messageMsg = '【金额返还】【跳过】用户Id：' . $userId . '；回退金额：' . $amount . '；订单类型|ID：' . $className . '|' . $orderId;
//                        InitCadCurrencyData::message($messageMsg);
//                        $this->successInfo[] = $messageMsg;
//                        $this->successIds[] = [
//                            'type' => $className,
//                            'id' => $orderId,
//                        ];
//                        continue;
//                    }
                }
                // 回退金额
                $messageMsg = '【金额返还】用户Id：' . $userId . '；回退金额：' . $amount . '；订单类型|ID：' . $className . '|' . $orderId . '；订单日期：' . $createAt;
                InitCadCurrencyData::message($messageMsg);
                $userPanel->chargeForUserId($userId, $amount, $currency, true, null, $remark, $mate);

                $this->successInfo[] = $messageMsg;
                $this->successIds[] = [
                    'type' => $className,
                    'id' => $orderId,
                    'mate' => $mate,
                ];
                $this->saveRefreshLogData();
            } catch (\Throwable $e) {
                InitCadCurrencyData::message('【严重错误】【金额返还报错】用户Id：' . $userId . '；回退金额：' . $amount . '；订单类型|ID：' . $className . '|' . $orderId . '；订单日期：' . $createAt, 'error');
                InitCadCurrencyData::message('【严重错误】【金额返还报错】错误信息：' . $e->getMessage() . '；代码行数：' . $e->getLine(), 'error');
                $this->errorInfo[] = '【严重错误】【金额返还报错】用户Id：' . $userId . '；回退金额：' . $amount . '；订单类型|ID：' . $className . '|' . $orderId . '；订单日期：' . $createAt . '；错误信息：' . $e->getMessage();
                $this->errorIds[] = [
                    'type' => $className,
                    'id' => $orderId,
                    'mate' => $mate,
                ];
                $this->saveRefreshLogData();
            }
        }

        $this->saveRefreshLogData();
        // 继续递归拿取下一页数据
        $page++;
        return $this->handleNoBills($userPanel, $warehouseId, $page);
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
}
