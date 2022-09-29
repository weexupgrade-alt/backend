<?php

// 针对用户的渠道配置
// - 匹配0个
// * 匹配全部


return [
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
