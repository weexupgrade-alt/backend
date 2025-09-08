<?php

namespace App\Http\Controllers\Api\SfExpress;

use Illuminate\Http\Request;

class CommoditiesController extends SfExpressController
{
    // 3.1 商品下发接口
    public function commodityCreate(Request $request)
    {
        return [
            'Response' => [
                '_attr' => ['service' => 'DOWNLOAD_ITEM_SERVICE'],
                'Head'  => 'OK',
                'Body'  => [
                    'DownloadOmsItemResponse' => [
                        'AcceptedTransactions' => 1,
                        'RejectedTransactions' => 0,
                        'Message'              => 'SKU success: 1 fail: 0',
                        'Items'                => [
                            'Item' => [
                                [
                                    'TransactionId' => '1744163736731_135447098_66442',
                                    'Result'        => 1
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ];
    }
}
