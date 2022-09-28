<?php

// 针对用户的渠道配置
// - 匹配0个
// * 匹配全部


return [
  "direct_order" => [
    "80000" => [
      "allow" => ["ZIPTO_LTWT", "ZIPTO_PS", "ZIPTO_USPS"],
      "deny" => ["-"], // 没有禁止渠道
      "operate" => "or",
    ],
    "81260" => [
      "allow" => ["ZIPTO_LTWT", "ZIPTO_PS", "ZIPTO_USPS"],
      "deny" => ["-"], // 没有禁止渠道
      "operate" => "or",
      "settings" => [
        "ZIPTO_USPS" => [
          "price_table" => "81260/zipto_usps",
          "price_table_weight_unit" => "oz"
        ],
        'ZIPTO_PS' => [
          'price_table' => '81260/zipto_ps',
          'price_table_weight_unit' => 'g',
        ],
        'ZIPTO_LTWT' => [
          'price_table' => '81260/zipto_ltwt',
          'price_table_weight_unit' => 'g',
        ],
        'DHL_EC_Expedited_Max' => [
          'price_table' => '81260/dhl_ec_exp_max',
          'price_table_weight_unit' => 'g',
        ],
      ]
    ],
    "82275" => [
      "allow" => ["ZIPTO_LTWT", "ZIPTO_PS"],
      "deny" => ["-"], // 没有禁止渠道
      "operate" => "or",
      "settings" => [
        'ZIPTO_PS' => [
          'price_table' => '82275/zipto_ps',
          'price_table_weight_unit' => 'g',
        ],
        'ZIPTO_LTWT' => [
          'price_table' => '82275/zipto_ltwt',
          'price_table_weight_unit' => 'g',
        ],
      ]
    ],
    "81535" => [
      "allow" => ["ZIPTO_LTWT", "ZIPTO_PS"],
      "deny" => ["-"], // 没有禁止渠道
      "operate" => "or",
      "settings" => [
        "ZIPTO_PS" => [
          "zone_table" => "81535/zipto_ps_zone",
          "price_table" => "81535/zipto_ps",
          "price_table_weight_unit" => "lb",
          "weight_limit" => "0-15",
          "weight_limit_unit" => "lb",
          "has_price_before_label" => true, // 获得label之前必须有价格
          "return_order_id_label" => false, // 是否隐藏原版label而返回zipto订单ID生成的label
        ],
        "ZIPTO_LTWT" => [
          "zone_table" => "81535/zipto_ltwt_zone",
          "price_table" => "81535/zipto_ltwt",
          "price_table_weight_unit" => "oz",
          "price_without_zone" => true, // 不使用zone来查询价格
          "weight_limit" => "0-15.9999",
          "weight_limit_unit" => "oz",
          "has_price_before_label" => true, // 获得label之前必须有价格
          "return_order_id_label" => false, // 是否隐藏原版label而返回zipto订单ID生成的label
        ],
      ],
    ],
    "81569" => [
      "allow" => ["ZIPTO_LTWT", "ZIPTO_PS"],
      "deny" => ["*"], // 禁止所有渠道
      "operate" => "or",
      "settings" => [
        "ZIPTO_PS" => [
          "zone_table" => "81569/osm_zone",
          "price_table" => "81569/zipto_ps",
          "price_table_weight_unit" => "lb",
          "weight_limit" => "0-10",
          "weight_limit_unit" => "lb",
          "has_price_before_label" => false, // 获得label之前必须有价格
          "return_order_id_label" => false, // 是否隐藏原版label而返回zipto订单ID生成的label
        ],
        "ZIPTO_LTWT" => [
          "zone_table" => "81569/osm_zone",
          "price_table" => "81569/zipto_ltwt",
          "price_table_weight_unit" => "oz",
          "weight_limit" => "0-15.9999",
          "weight_limit_unit" => "oz",
          "has_price_before_label" => false, // 获得label之前必须有价格
          "return_order_id_label" => false, // 是否隐藏原版label而返回zipto订单ID生成的label
        ],
      ],
    ],
    "default" => [
      "allow" => ["*"],
      "deny" => ["ZIPTO_LTWT", "ZIPTO_PS", "ZIPTO_USPS"],
      "operate" => "and",
    ],
  ],
  "outbound_order" => [
      // 禁止 FedEx
    "81412" => [
      "allow" => ["*"], // 允许所有渠道
      "deny" => ["FedEx"], // 禁止FedEx渠道
      "operate" => "and",
    ],
      // 只允许 "ZIPTO_EXP", "PAC_SS"
    "81413" => [
      // TODO 2021-10-21 ZIPTO_EXP_PLUS_SP disabled
      "allow" => ["ZIPTO_EXP", "PAC_SS"],
      "deny" => ["*"], // 禁止所有渠道
      "operate" => "or",
    ],
      // 只允许 "ZIPTO_EXP", "PAC_SS"
    "81578" => [
      // TODO 2021-10-21 ZIPTO_EXP_PLUS_SP disabled
      "allow" => ["ZIPTO_EXP", "PAC_SS"],
      "deny" => ["*"], // 禁止所有渠道
      "operate" => "or",
    ],
      // 只允许 "PAC_SS"
    "81569" => [
      "allow" => ["PAC_SS"],
      "deny" => ["*"],
      "operate" => "or",
    ],
      // 其他只禁止：["ZIPTO_LTWT", "ZIPTO_PS", "ZIPTO_USPS"]
    "default" => [
      "allow" => ["*"],
      "deny" => ["ZIPTO_LTWT", "ZIPTO_PS", "ZIPTO_USPS"],
      "operate" => "and",
    ],
  ],
];
