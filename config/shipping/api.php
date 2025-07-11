<?php

return [
    'endicia' => ['class' => \App\Services\Internal\Logistics\Endicia::class],
    'asendia' => ['class' => \App\Services\Internal\Logistics\Asendia::class],
    'ups' => ['class' => \App\Services\Internal\Logistics\Ups::class],
    'dhl' => ['class' => \App\Services\Internal\Logistics\Dhl::class],
    'osm' => ['class' => \App\Services\Internal\Logistics\Osm::class],
    'zipto_exp' => ['class' => \App\Services\Internal\Logistics\Osm::class],
    'void' => ['class' => \App\Services\Internal\Logistics\VoidCarrier::class],
    'fedex' => ['class' => \App\Services\Internal\Logistics\FedEx::class],
    'fedex_large' => ['class' => \App\Services\Internal\Logistics\FedExLarge::class],
    'post_cad' => ['class' => \App\Services\Internal\Logistics\PostCad::class],
    'ups_cad' => ['class' => \App\Services\Internal\Logistics\UpsCad::class],
    'ck1_fedex' => ['class' => \App\Services\Internal\Logistics\VoidCarrier::class],
    'ck1_usps' => ['class' => \App\Services\Internal\Logistics\VoidCarrier::class],
    'kcl_usps' => ['class' => \App\Services\Internal\Logistics\VoidCarrier::class],
    'uniuni' => ['class' => \App\Services\Internal\Logistics\UniUni::class],
];
