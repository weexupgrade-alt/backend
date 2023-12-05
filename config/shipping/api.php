<?php

return [
    'endicia' => ['class' => App\Services\Logistics\Endicia::class],
    'asendia' => ['class' => App\Services\Logistics\Asendia::class],
    'ups' => ['class' => App\Services\Logistics\Ups::class],
    'dhl' => ['class' => App\Services\Logistics\Dhl::class],
    'osm' => ['class' => App\Services\Logistics\Osm::class],
    'zipto_exp' => ['class' => App\Services\Logistics\Osm::class],
    'void' => ['class' => App\Services\Logistics\VoidCarrier::class],
    'fedex' => ['class' => App\Services\Logistics\FedEx::class],
    'fedex_large' => ['class' => App\Services\Logistics\FedExLarge::class],
    'ck1_fedex' => ['class' => App\Services\Logistics\Chukouyi\FedEx::class],
    'ck1_usps' => ['class' => App\Services\Logistics\Chukouyi\USPS::class],
    'kcl_usps' => ['class' => App\Services\Logistics\Kaicangle\ZiptoUSPS::class],
    'post_cad' => ['class' => App\Services\Logistics\PostCad::class],
    'ups_cad' => ['class' => App\Services\Logistics\UpsCad::class],
];
