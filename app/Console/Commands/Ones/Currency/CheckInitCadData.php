<?php

namespace App\Console\Commands\Ones\Currency;

use App\BulkWarehouseEntry;
use App\ChargeDetail;

class CheckInitCadData extends \Illuminate\Console\Command
{
    protected $signature = 'ones:check-init-cad-data';

    protected $description = '一次性脚本，加币上线初始化之后，检查初始化情况';

    public string $currency = 'CAD';

    public function handle(): void
    {
        /**
         * 主要检查两个方面，
         * 1. 涉及到的订单 币种是否已经完成修改
         * 2. 扣费项是否有chargeDetail记录
         */
        // 拿取已经重新扣费的订单
        InitCadCurrencyData::message("【检查】开始查找重新扣费运行记录");
        $fileContent = InitCadCurrencyData::getRecordIdsInfo(storage_path() . '/currency_init/rebate');
        if ($fileContent === null) {
            InitCadCurrencyData::message("【严重错误】【检查】没有查找到重新扣费运行日志", 'error');
            return ;
        }
        if (empty($fileContent['ids'])) {
            InitCadCurrencyData::message("【严重错误】【检查】重新扣费日志没有数据记录", 'error');
            return ;
        }

        foreach ($fileContent['ids'] as $ids) {
            $type = $ids['type'];
            $id = $ids['id'];

            // 查找对应订单
            $order = ($type)::query()->find($id);
            try {
                if ($order->currency == $this->currency) {
                    InitCadCurrencyData::message('【检查】订单币种修改正常：订单类型：' . $type . '；订单ID：' . $id);
                } else {
                    InitCadCurrencyData::message('【严重错误】【检查】订单币种修改异常：订单类型：' . $type . '；订单ID：' . $id);
                }
            } catch (\Throwable $e) {
                InitCadCurrencyData::message('【严重错误】【检查】订单币种修改异常：订单类型：' . $type . '；订单ID：' . $id . '；错误原因：' . $e->getMessage());
            }

            // 查找扣费chargeDetail
            $chargeDetail = ChargeDetail::query()
                ->where('chargeable_id', $id)
                ->where('chargeable_type', $type)
                ->where('currency', $this->currency)
                ->first();
            if (!empty($chargeDetail)) {
                InitCadCurrencyData::message('【检查】订单重新扣费chargeDetail计费正常：订单类型：' . $type . '；订单ID：' . $id);
            }
        }

        InitCadCurrencyData::message("【检查】开始查找修改订单币种运行记录");
        $fileContent = InitCadCurrencyData::getRecordIdsInfo(storage_path() . '/currency_init/update_order_currency');
        if ($fileContent === null) {
            InitCadCurrencyData::message("【严重错误】【检查】没有查找到修改订单币种运行日志", 'error');
            return ;
        }
        if (empty($fileContent['ids'])) {
            InitCadCurrencyData::message("【严重错误】【检查】修改订单币种日志没有数据记录", 'error');
            return ;
        }

        foreach ($fileContent['ids'] as $ids) {
            $type = $ids['type'];
            $id = $ids['id'];

            // 查找对应订单
            $order = ($type)::query()->find($id);
            if (empty($order)) {
                $order = ($type)::query()->withTrashed()->find($id);
            }

            try {
                if ($order->currency == $this->currency) {
                    InitCadCurrencyData::message('【检查】订单币种修改正常：订单类型：' . $type . '；订单ID：' . $id);
                } else {
                    InitCadCurrencyData::message('【严重错误】【检查】订单币种修改异常：订单类型：' . $type . '；订单ID：' . $id);
                }
            } catch (\Throwable $e) {
                InitCadCurrencyData::message('【严重错误】【检查】订单币种修改异常：订单类型：' . $type . '；订单ID：' . $id . '；错误原因：' . $e->getMessage());
            }

            // 查找扣费chargeDetail
            $chargeDetail = ChargeDetail::query()
                ->where('chargeable_id', $id)
                ->where('chargeable_type', $type)
                ->where('currency', $this->currency)
                ->first();
            if (!empty($chargeDetail)) {
                InitCadCurrencyData::message('【检查】订单重新扣费chargeDetail计费正常：订单类型：' . $type . '；订单ID：' . $id);
            }
        }
    }
}
