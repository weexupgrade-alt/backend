<?php

namespace App\Services\Global\QueryFilter\FeatureFilter;

use Illuminate\Support\Facades\Config as ACfg;

class Config
{
    /**
     * 配置
     * @return array[]
     */
    public function value(): array
    {
        return [
            //加币无法访问卡车
            "currency-cad-reject-truck" => [
                //过滤规则。如指定的仓库、币种、用户
                "filter" => [
                    //'custom_filter' => fn() => $this->filterCurrency([Warehouse::CURRENCY_CAD]) || $this->filterWarehouseId([1]),
                    'currency_cad_filter' => [
                        "currency" => ACfg::get("feature_filter.currency-cad-reject-truck.currency"),
                        //"warehouse_id"=>1,
                        //"user_id"=>[80000,80001],
                    ],
                ],
                //允许访问或拒绝访问的路由
                //注意：如果allow和reject都配置，则只会reject生效
                "accessible" => [
                    "route" => [
                        "allow" => [],
                        "reject" => ACfg::get("feature_filter.currency-cad-reject-truck.reject_route"),
                    ],
                ],
                //错误提示
                "response" => [
                    "message" => __(ACfg::get("feature_filter.currency-cad-reject-truck.response.message")),
                    "code" => ACfg::get("feature_filter.currency-cad-reject-truck.response.code"),
                ]
            ],
        ];
    }
}
