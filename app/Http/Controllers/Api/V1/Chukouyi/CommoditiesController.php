<?php

namespace App\Http\Controllers\Api\V1\Chukouyi;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Api\V1\ApiController;
use App\OutboundOrder;
use Illuminate\Http\Request;
use Auth;
use Illuminate\Support\Facades\DB;

class CommoditiesController extends ApiController
{
    public function store(Request $request)
    {
        $res = $request->json();
        $data = [];
        foreach ($res as $key => $val) {
            $row['SKU']    = $val['Number'];
            $row['width']  = $val['Size']['Width'];
            $row['height'] = $val['Size']['Height'];
            $row['length'] = $val['Size']['Length'];
            $row['weight'] = $val['Weight']['Value'];
            $row['declareChineseName'] = $val['CustomsDeclaration']['DeclaredName'];
            $row['declareEnglishName'] = $val['CustomsDeclaration']['DeclaredName'];
            $row['declareValue'] = $val['CustomsDeclaration']['DeclaredValue']['Amount'];
            $row['user_id'] = Auth::user()->id;
            $data[]  = $row;
        }
        try {
            DB::transaction(function () use ($data) {
                DB::table('commodities')->insert($data);
            }, 1);
        } catch (\Exception $exception) {
            Helper::custom_logs('chukouyi_error', "SKU推送失败:" . $exception->getMessage());
            throw new LogicException('创建失败');
        }

        return response()->json(['message' => '创建成功'], 200);
    }
}
