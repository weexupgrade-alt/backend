<?php

return [
    'endicia' => ['class' => App\Services\Logistics\Endicia::class],
    'ups' => ['class' => App\Services\Logistics\Ups::class],
    'dhl' => ['class' => App\Services\Logistics\Dhl::class],
    'fedex' => ['class' => App\Services\Logistics\FedEx::class],
    'zipto_usps' => ['class' => App\Services\Logistics\ZiptoUsps::class],
    'osm' => ['class' => App\Services\Logistics\Osm::class],
    'void' => ['class' => App\Services\Logistics\VoidCarrier::class],
    'zipto_exp' => ['class' => App\Services\Logistics\Exp::class]
];
