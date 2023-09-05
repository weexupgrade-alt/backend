<?php

namespace App\Console\Commands\Ones\Currency;

use App\User;
use Carbon\Carbon;
use Illuminate\Console\Command;

class RollBackCadReturnMoney extends Command
{
    protected $signature = 'ones:roll-back-cad-return-money';

    protected $description = '一次性脚本，应对加币初始化时候的最悲观的情况，回滚之前返还的用户美元';

    public function handle(): void
    {
        // 此脚本回滚逻辑，拿到之前返还给用户的余额 在进行重新扣除
        // 拿取运行返还金额的日志
        InitCadCurrencyData::message('【回滚返还美元】开始进行回滚返还美元操作');
        InitCadCurrencyData::message('【回滚返还美元】读取返还美元日志记录');
        $logFile = storage_path() . '/currency_init/return_money';
        $fileContent = InitCadCurrencyData::getRecordIdsInfo($logFile);
        if (empty($fileContent)) {
            InitCadCurrencyData::message('【严重错误】【回滚返还美元】返还美元运行日志没有查找到日志文件，路径：' . $logFile, 'error');
            return ;
        }

        if (empty($fileContent['ids'])) {
            InitCadCurrencyData::message('【严重错误】【回滚返还美元】返还美元运行日志没有查找到详细记录', 'error');
            return ;
        }
        InitCadCurrencyData::message('【回滚返还美元】读取返还美元日志记录成功，订单总量：' . count($fileContent['ids']));

        $userPanel = app('user_panel');

        foreach ($fileContent['ids'] as $idContent) {
            $id = $idContent['id'];
            $className = $idContent['type'];
            $mate = $idContent['mate'];
            $originInvoices = $mate['originInvoices']; // mate 详细继续

            $warehouseId = $originInvoices['warehouse_id'];
            /** @var User $user */
            $user = User::query()->find($originInvoices['user_id']);
            $mode = $originInvoices['mode'];
            $planAmount = $originInvoices['plan_amount'];
            $currency = $originInvoices['currency'];
            $createAt = $originInvoices['createdAt'];

            $invoices = [[
                "name" => "CHARGING_MANUAL",
                "plan_amount" => $planAmount,
                "charged_at" => Carbon::now("UTC"),
                "identifier_type" => "USER_CHARGING",
                "identifier" => $user->id,
                "mode" => $mode,
            ]];

            InitCadCurrencyData::message('【回滚返还美元】开始进行回滚订单，订单类型：' . $className . ';订单id：' . $id . '；订单日期：' . $createAt);

            try {
                // 执行扣费接口重新扣费，
                $userPanel->pay($user, $warehouseId, $mode, $invoices, $planAmount, $currency);
                InitCadCurrencyData::message('【回滚返还美元】回滚返还美元成功，订单类型：' . $className . '；订单id：' . $id . ';订单日期' . $createAt);
            } catch (\Throwable $e) {
                $messageMsg = '【严重错误】【回滚返还美元】回滚返还美元失败，订单类型：' . $className . '订单id：' . $id . ';订单日期' . $createAt;
                $messageMsg .= ';错误信息：' . $e->getMessage();
                InitCadCurrencyData::message($messageMsg, 'error');
            }
        }
    }
}
