<?php

namespace App\Services\ExcelReader;

use App\Helper;
use App\OutboundOrder;
use App\Services\EBay\EBayService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;

class SyncEbayOrderExcelReader implements ToCollection, WithHeadingRow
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
            Helper::writeLog("syncEbay", $params);
            // $service->syncEbayOrder($params);
        }
    }

}
