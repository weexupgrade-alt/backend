<?php

namespace App\Http\Controllers\Api\Temu;

use App\Helper;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class TemuController extends Controller
{
    // TODO: 后期初始化或者公共函数提取到这个来里面来

    public function splitLogic($orderList, $consignee): array
    {
        //TODO: 拆单逻辑 & 校验逻辑
        return collect($orderList)->chunk(100)->toArray();
    }

    /**
     * 统一数据格式
     * @param $orderList
     * @return array
     */
    public function arrangeOrderList($orderList): array
    {
        return collect($orderList)->chunk(10000)->toArray();
    }


    /**
     * @desc   将数组的key转换为下划线命名
     * @param  array  $preData
     * @return array
     */
    public function arrayKeyToSnake(array $preData): array
    {
        $data = [];
        foreach ($preData as $key => $value) {
            $data[snake_case($key)] = $value;
        }
        return $data;
    }
}
