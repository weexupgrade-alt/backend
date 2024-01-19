<?php

return [
    //加币无法访问卡车和虚拟仓
    "currency-cad-reject-truck" => [
        //加币
        "currency" => ["CAD"],
        //拒绝访问的地址明细
        "reject_route" => ["truck-service/", "truck-service/*", "home/direct-orders", "home/direct-orders/*"],
        //返回错误提示
        "response" => [
            "message" => "exceptions.permission_denied",
            "code" => 422
        ]
    ],
];
