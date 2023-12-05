<?php

namespace App\Console\Commands\Ones\Currency;

use App\Exceptions\LogicException;
use App\Services\UserPanel\UserPanelService;
use App\Warehouse;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Console\Command;

class RollBackCadCurrency extends Command
{
    protected $signature = 'ones:roll-back-cad-currency {--warehouseId=9,12}';

    protected $description = '一次性脚本，应对加币初始化时候的最悲观的情况，回滚之前重新扣费的加币金额，重新给用户返还回去';

    public function handle(): void
    {
        // 首先返还用户扣除的加币金额
        // 然后修改订单币种
        $userPanel = app('user_panel');

        InitCadCurrencyData::message("--------------------\n【提示】开始根据仓库查询处理返还加币未出账流水：");
        InitCadCurrencyData::message("【提示】开始查找是否有运行记录");

        $logFile = storage_path() . '/currency_init/rebate';
        $fileContent = InitCadCurrencyData::getRecordIdsInfo($logFile);
        if (empty($fileContent)) {
            InitCadCurrencyData::message('【严重错误】【回滚加币金额返还】未查找到日志运行文件：' . $logFile);
        }

        // 首先获取仓库ID
        $warehouseIdStr = $this->option('warehouseId');
        $warehouseIds = explode(',', $warehouseIdStr);

        foreach ($warehouseIds as $warehouseId) {
            InitCadCurrencyData::message('【提示】当前处理仓库：' . $warehouseId);
            // 递归处理未出账流水，日志在递归中记录
            $this->handleNoBills($userPanel, $warehouseId);
            // 处理订单币种回滚
            $this->orderRollBackCurrency($fileContent);
        }
    }

    /**
     * 拿取重新扣费日志记录
     * @return void
     */
    public function orderRollBackCurrency($fileContent)
    {
        InitCadCurrencyData::message('【提示】开始运行回滚用户加币重新扣费订单币种数据');
        foreach ($fileContent['ids'] as $idContent) {
            try {
                $className = $idContent['type'];
                $id = $idContent['id'];

                // 查找对应订单
                $order = ($className)::query()->find($id);
                if ($order->currency == Warehouse::CURRENCY_CAD) {
                    $order->currency = Warehouse::CURRENCY_USD;
                    $order->save();
                    InitCadCurrencyData::message('【提示】订单类型：' . $className . '；订单id：' . $id . '；以回滚币种');
                }
            } catch (\Throwable $e) {
                InitCadCurrencyData::message('【严重错误】【提示】订单类型：' . $className . '；订单id：' . $id . '；回滚币种出错：错误信息：' . $e->getMessage());
            }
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
            'currency' => Warehouse::CURRENCY_CAD,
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

        InitCadCurrencyData::message('【提示】【回滚加币金额返还】当前处理仓库：' . $warehouseId . '；未出账订单数据总量：' . $response['data']['total_count'] . '；当前处理页码：' . $page);
        // 开始处理数据
        $dataList = $response['data']['statements'];
        foreach ($dataList as $data) {
            try {
                // 1. 将对应余额回退到用户钱包
                $userId = $data['user_id'];
                $remark = '金额返还';
                $amount = $data['plan_amount'];
                $currency = $data['currency'];
                $className = $data['identifier_type'];
                $orderId = $data['identifier'];
                $mate = [
                    'originInvoices' => $data
                ];
                $createAt = $data['createdAt'];

                // 回退金额
                $messageMsg = '【提示】【加币金额返还】用户Id：' . $userId . '；回退金额：' . $amount . '；订单类型|ID：' . $className . '|' . $orderId . '；订单日期：' . $createAt;
                InitCadCurrencyData::message($messageMsg);
                $userPanel->chargeForUserId($userId, $amount, $currency, true, null, $remark, $mate);
            } catch (\Throwable $e) {
                InitCadCurrencyData::message('【严重错误】【加币金额返还】用户Id：' . $userId . '；回退金额：' . $amount . '；订单类型|ID：' . $className . '|' . $orderId . '；订单日期：' . $createAt, 'error');
                InitCadCurrencyData::message('【严重错误】【加币金额返还】错误信息：' . $e->getMessage() . '；代码行数：' . $e->getLine(), 'error');
            }
        }

        // 继续递归拿取下一页数据
        $page++;
        return $this->handleNoBills($userPanel, $warehouseId, $page);
    }
}
