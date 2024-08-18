<?php

namespace App\Http\Controllers\Api\V1\Chukouyi;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Api\V1\ApiController;
use App\OutboundOrder;
use App\UniqueCommodity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CommoditiesController extends ApiController
{
    public function store(Request $request)
    {
        $res = $request->json();
        $data = [];
        try {
            DB::transaction(function () use ($data, $res) {
                foreach ($res as $key => $val) {
                    $commodity = new Commodity([
                        'SKU' => $val['Number'],
                        'width' => $val['Size']['Width'],
                        'height' => $val['Size']['Height'],
                        'length' => $val['Size']['Length'],
                        'weight' => $val['Weight']['Value'],
                        'declareChineseName' => $val['CustomsDeclaration']['DeclaredName'],
                        'declareEnglishName' => $val['CustomsDeclaration']['DeclaredName'],
                        'declareValue' => $val['CustomsDeclaration']['DeclaredValue']['Amount'],
                        'user_id' => Auth::user()->id,
                    ]);
                    $commodity->save();
                    // 往「唯一产品」表插入一份
                    $commodity->refresh();
                    $uniqueCommodity = new UniqueCommodity($commodity->toArray());
                    $uniqueCommodity->id = $commodity->id;
                    $uniqueCommodity->save();

                    // 更新商品的 unique_commodity_id
                    $commodity->unique_commodity_id = $uniqueCommodity->id;
                    $commodity->save();
                }
            }, 1);
        } catch (\Exception $exception) {
            Helper::WriteLog('chukouyi_error', "SKU推送失败:" . $exception->getMessage());
            throw new LogicException('创建失败');
        }

        return response()->json(['message' => '创建成功'], 200);
    }
}
