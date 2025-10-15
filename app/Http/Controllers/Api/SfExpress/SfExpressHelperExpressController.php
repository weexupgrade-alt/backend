<?php

namespace App\Http\Controllers\Api\SfExpress;

use App\Models\SfExpress\SfCommodity;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class SfExpressHelperExpressController extends SfExpressController
{
    public function makeSign(Request $request)
    {
        $xmlArray = [
            'Response' => [
                '_attr' => [
                    'service' => 'UPLOAD_ITEM_SERVICE',
                    'lang'    => 'zh-CN'
                ],
                'Head'  => 'OK',
                'Body'  => [
                    'UploadOmsItemResponse' => [
                        'AcceptedTransactions' => '处理成功条数',
                        'RejectedTransactions' => '处理失败条数',
                        'Message'              => '处理结果信息描述',
                        'Items'                => [
                            'Item' => [
                                [
                                    'TransactionId' => '事务ID',
                                    'Result'        => '处理结果',
                                    'Note'          => '备注，如处理失败，此处可备注原因'
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ];
        $xmlArray = [
            'Response' => [
                '_attr' => [
                    'service' => 'UPLOAD_ITEM_SERVICE'
                ],
                'Head'  => 'ERR',
                'Error' => [
                    '_attr'  => [
                        'code' => '0****'
                    ],
                    '_value' => '系统异常（错误详细信息）'
                ]
            ]
        ];
        $xml = SfTools::arrayToXml($xmlArray);
        return response($xml, 200)->header('Content-Type', 'application/xml');
    }

    public function test(Request $request)
    {
        $json = $request->getContent();
        $xml = json_decode($json, true)['logistics_interface'];
        $xml = str_replace(["\r", "\n"], '', $xml);
        echo $xml;
        dd();
        $xml = SfTools::arrayToXml([
            'Request' => [
                '_attr' => ['service' => 'UPLOAD_ITEM_SERVICE', 'lang' => 'zh-CN'],
                'Head'  => [
                    'AccessCode' => '接入编码',
                    'Checkword'  => '校验码'
                ],
                'Body'  => [
                    'UploadOmsItemRequest' => [
                        'SysCode' => 'WMS系统编码',
                        'Items'   => [
                            'Item' => [
                                [
                                    'TransactionId' => '事务ID，去重用',
                                    'CompanyCode'   => '货主编码',
                                    'SkuNo'         => '商品编码'
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ]);
        $request = [
            'logistics_interface' => $xml,
            'sys_code'            => SfTools::getSfSysCode(),
            'data_digest'         => SfTools::makeSign($xml)
        ];
        $response = Http::timeout(20)
            ->retry(3, 1000)
            ->asForm()
            ->withHeaders([
                'Content-Type' => 'application/x-www-form-urlencoded',
            ])
            ->post('http://nginx:9999/api/sf/make-sign', $request);


        // 获取原始响应内容
        $raw = $response->body();

        return SfTools::xmlToArray($raw);

        return 'sf test';
    }
}
