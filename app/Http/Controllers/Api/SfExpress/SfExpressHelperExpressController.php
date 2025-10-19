<?php

namespace App\Http\Controllers\Api\SfExpress;

use App\Models\SfExpress\SfCommodity;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

// @codingStandardsIgnoreStart
class SfExpressHelperExpressController extends SfExpressController
{
    public function makeSign(Request $request)
    {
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
        $request = $request->all();
        $xml = $request['logistics_interface'];
        $xml = str_replace(["\r", "\n"], '', $xml);
        return $xml;
    }
}
// @codingStandardsIgnoreEnd
