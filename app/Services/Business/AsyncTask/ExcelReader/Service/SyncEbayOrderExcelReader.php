<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service;

use App\Helper;
use App\OutboundOrder;
use App\Services\External\EBay\EBayService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;

class SyncEbayOrderExcelReader implements WithColumnLimit, ToCollection, WithHeadingRow
{
    public function __construct()
    {
        HeadingRowFormatter::extend('custom', function ($value) {
            $map = [
                '订单ID' => 'orderId',
                'ebayTransactionID' => 'ebayTransactionID',
                'ebayItemID' => 'ebayItemID',
            ];
            return $map[$value] ?? null;
        });
    }

    /**
     * 限制读取的最大列，优化导入速度
     * @link https://github.com/zipto/backend-app/issues/2853
     * @return string
     */
    public function endColumn(): string
    {
        return 'Z';
    }

    public function collection(Collection $rows)
    {
        $service = new EBayService();
        foreach ($rows as $row) {
            $order = OutboundOrder::where('orderId', $row['orderId'])->first();
            if (empty($order)) {
                Helper::writeLog("syncEbay", ['msg' => '订单未找到', 'orderId' => $row['orderId']]);
                continue;
            }
            $params = $service->buildEabyParams($order, [
                'ebayItemID' => $row['ebayItemID'],
                'ebayTransactionID' => $row['ebayTransactionID'],
            ]);
            // Helper::writeLog("syncEbay", $params);
            $service->syncEbayOrder($params);
        }
    }
}
