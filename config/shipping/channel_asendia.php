<?php

$trackingUrl = 'https://a1.asendiausa.com/tracking/?trackingnumber=';

return [
    'E-PAQ-SELECT' => [
        'name' => 'E-PAQ-SELECT',
        'chinese_name' => 'E-PAQ-SELECT',
        'english_name' => 'E-PAQ-SELECT',
        'api' => 'asendia',
        'api_params' => [
            'ProductCode' => 'A123'
        ],
        'international_channel' => true,
        'weight_limit' => '0-29.7',
        'weight_limit_unit' => 'kg',
        'length_limit' => '<78.5',
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<137',
        'dimension_limit_unit' => 'cm',
        'zone_table' => 'asendia_e_paq_zone',
        'price_table' => 'asendia_e_paq_select',
        'price_table_weight_unit' => 'kg',
        'label_watermark_params' => [
            'fontsize' => 700,
            'g' => 'nw',
            'x' => '850',
            'y' => '980'
        ],
        'tracking_url' => $trackingUrl,
    ],
    'E-PAQ-STANDARD' => [
        'name' => 'E-PAQ-STANDARD',
        'chinese_name' => 'E-PAQ-STANDARD',
        'english_name' => 'E-PAQ-STANDARD',
        'api' => 'asendia',
        'api_params' => [
            'ProductCode' => 'PAR'
        ],
        'international_channel' => true,
        'weight_limit' => '0-1996',
        'weight_limit_unit' => 'g',
        'length_limit' => '(15-60)',
        'height_limit' => '>10',
        'dimension_equation' => 'L+W+H',
        'dimension_limit' => '<91',
        'dimension_limit_unit' => 'cm',
        'zone_table' => 'asendia_e_paq_zone',
        'price_table' => 'asendia_e_paq_standard',
        'price_table_weight_unit' => 'g',
        'label_watermark_params' => [
            'fontsize' => 700,
            'g' => 'nw',
            'x' => '850',
            'y' => '980'
        ],
        'tracking_url' => $trackingUrl,
    ],
    'E-PAQ-PLUS' => [
        'name' => 'E-PAQ-PLUS',
        'chinese_name' => 'E-PAQ-PLUS',
        'english_name' => 'E-PAQ-PLUS',
        'api' => 'asendia',
        'api_params' => [
            'ProductCode' => 'SDU'
        ],
        'international_channel' => true,
        'weight_limit' => '0-1996',
        'weight_limit_unit' => 'g',
        'length_limit' => '(15-60)',
        'height_limit' => '>10',
        'dimension_equation' => 'L+W+H',
        'dimension_limit' => '<91',
        'dimension_limit_unit' => 'cm',
        'zone_table' => 'asendia_e_paq_zone',
        'price_table' => 'asendia_e_paq_plus',
        'price_table_weight_unit' => 'g',
        'label_watermark_params' => [
            'fontsize' => 700,
            'g' => 'nw',
            'x' => '850',
            'y' => '980'
        ],
        'tracking_url' => $trackingUrl,
    ],
];
