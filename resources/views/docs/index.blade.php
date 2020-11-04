<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <title>至美通</title>
  <link href="/css/markdown.css" rel="stylesheet">
  <style>
    .markdown-body {
      box-sizing: border-box;
      min-width: 200px;
      max-width: 980px;
      margin: 0 auto;
      padding: 45px;
    }
  </style>
</head>
<body>
<article class="markdown-body">
  @markdown
  # Zipto 简易 API 文档

  ## 1.获取 API Token

  用户（user）

  - 进入 /home/personal-tokens（账号管理）菜单下的 API Tokens 页面生成用于发送需要鉴权 API 请求的 Token。
  - 点击创建新 Tokens，并为该 Token 命名。
  - 新生成的 API Token 为“阅后即焚”模式，所以请在复制粘贴后妥善保管。当然，即使遗失了某一个 Token 也可以在该页面将遗忘的 Token 删除并重新创建一个。新生成 Token 后，旧的 Token 自动失效。
  - 每个Token的访问频率限制为150次/分钟，超过频率限制返回`Too many attempt`，15分钟后自动解除限制。

  ## 2. Endpoints
  请求地址：
  ```bash
  生成环境地址：https://portal.zipto.cn
  测试环境地址：https://staging.zipto.cn
  ```

  所有 API 请求务必添加以下 Http Request Header，以 curl 为例：
  ```bash
  curl https://portal.zipto.cn/api/v1/user \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}" # 鉴权路由必须添加此 Header
  ```

  ### 2.1 运输渠道查询

  #### `Get` /api/v1/shipping-channels (*无需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/shipping-channels?key=ups \
  -H "X-Requested-With: XMLHttpRequest"
  ```

  #### 请求参数

  |  Arguments    |     |
  | ------------- | --- |
  | erp_name(required) |至美通合作ERP名称，支持ShopElf(网店精灵), IRBox(赛盒), MBang(马帮), TTool(通途), ECPP(ECPP), DXM(店小秘), 速递管家(SDGJ), ECang(易仓)，传值忽略括号内内容，如您使用的ERP不在列表中，请联系客服 |
  | key(optional) | 根据**渠道编号**，**中文名称**或**英文名称**查询渠道信息，若不提供，则返回所有渠道信息。  |

  #### 返回示例

  ```json
  [
    {
      "name": "UPS Ground",
      "key": "UPS_Grd"
    },
    {},
    {}
  ]
  ```

  ### 2.2 可用仓库查询

  #### `Get` /api/v1/warehouses (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/warehouses \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}"
  ```

  #### 返回示例

  ```json
  [
      {
          "id": 1,
          "country": "US",
          "code": "IL1"
      },
      {
          "id": 2,
          "country": "US",
          "code": "CA1"
      },
      {
          "id": 3,
          "country": "US",
          "code": "NC1"
      }
  ]
  ```

  ### 2.3 小包产品列表查询

  #### `Get` /api/v1/commodities (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/commodities?barCode={barCode} \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}"
  ```

  #### 请求参数

  |  Arguments    |     |
  | ------------- | --- |
  | erp_name(required) |至美通合作ERP名称，支持ShopElf(网店精灵), IRBox(赛盒), MBang(马帮), TTool(通途), ECPP(ECPP), DXM(店小秘), 速递管家(SDGJ), ECang(易仓)，传值忽略括号内内容，如您使用的ERP不在列表中，请联系客服 |
  | barCode(optional) | 小包产品条码 |
  | SKU(optional) | 小包产品SKU |
  | name(optional) | 小包产品中文名或英文名 |

  #### 返回示例

  ```json
  [
    {
        "id": 11834,
        "SKU": "abc222986441",
        "barCode": "8000000016",
        "declareEnglishName": "2222",
        "declareChineseName": "1111",
        "description": "1111",
        "declareValue": "111.00",
        "weight": "11.00",
        "width": "10.00",
        "height": "10.00",
        "length": "10.00",
        "platformSKU": "2344353455",
        "hsCode": "1111",
        "provenance": null,
        "hasBattery": false,
        "state": "enabled",
        "image": null,
        "url": null,
        "category_id": null,
        "user_id": 80000,
        "created_at": "2018-07-20 21:30:28",
        "updated_at": "2019-04-04 10:04:24",
        "deleted_at": null,
        "lower_than": null,
        "imageUrl": null
    }
  ]
  ```

  ### 2.4 大宗产品列表查询

  #### `Get` /api/v1/bulk-commodities (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/bulk-commodities?barCode={barCode} \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}"
  ```

  #### 请求参数

  |  Arguments    |     |
  | ------------- | --- |
  | erp_name(required) |至美通合作ERP名称，支持ShopElf(网店精灵), IRBox(赛盒), MBang(马帮), TTool(通途), ECPP(ECPP), DXM(店小秘), 速递管家(SDGJ), ECang(易仓)，传值忽略括号内内容，如您使用的ERP不在列表中，请联系客服 |
  | barCode(optional) | 大宗产品条码 |
  | SKU(optional) | 大宗产品SKU |
  | name(optional) | 大宗产品中文名或英文名 |

  #### 返回示例

  ```json
  [
    {
        "id": 11834,
        "SKU": "abc222986441",
        "barCode": "8000000016",
        "declareEnglishName": "2222",
        "declareChineseName": "1111",
        "description": "1111",
        "declareValue": "111.00",
        "weight": "11.00",
        "width": "10.00",
        "height": "10.00",
        "length": "10.00",
        "platformSKU": "2344353455",
        "hsCode": "1111",
        "provenance": null,
        "hasBattery": false,
        "state": "enabled",
        "image": null,
        "url": null,
        "category_id": null,
        "user_id": 80000,
        "created_at": "2018-07-20 21:30:28",
        "updated_at": "2019-04-04 10:04:24",
        "deleted_at": null,
        "lower_than": null,
        "imageUrl": null
    }
  ]
  ```

  ### 2.5 小包产品详情查询

  #### `Get` /api/v1/commodities/:key (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/commodities/{key} \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}"
  ```

  #### 请求参数

  |  Arguments    |     |
  | ------------- | --- |
  | key(required) | **小包产品条码**或**SKU** |
  | erp_name(required) |至美通合作ERP名称，支持ShopElf(网店精灵), IRBox(赛盒), MBang(马帮), TTool(通途), ECPP(ECPP), DXM(店小秘), 速递管家(SDGJ), ECang(易仓)，传值忽略括号内内容，如您使用的ERP不在列表中，请联系客服 |

  #### 返回示例

  ```json
  {
    "id": 11834,
    "SKU": "abc222986441",
    "barCode": "8000000016",
    "declareEnglishName": "2222",
    "declareChineseName": "1111",
    "description": "1111",
    "declareValue": "111.00",
    "weight": "11.00",
    "width": "10.00",
    "height": "10.00",
    "length": "10.00",
    "platformSKU": "2344353455",
    "hsCode": "1111",
    "provenance": null,
    "hasBattery": false,
    "state": "enabled",
    "image": null,
    "url": null,
    "category_id": null,
    "user_id": 80000,
    "created_at": "2018-07-20 21:30:28",
    "updated_at": "2019-04-04 10:04:24",
    "deleted_at": null,
    "lower_than": null,
    "imageUrl": null
  }
  ```

  ### 2.6 大宗产品详情查询

  #### `Get` /api/v1/bulk-commodities/:key (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/bulk-commodities/{key} \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}"
  ```

  #### 请求参数

  |  Arguments    |     |
  | ------------- | --- |
  | key(required) | **大宗产品条码**或**SKU** |
  | erp_name(required) |至美通合作ERP名称，支持ShopElf(网店精灵), IRBox(赛盒), MBang(马帮), TTool(通途), ECPP(ECPP), DXM(店小秘), 速递管家(SDGJ), ECang(易仓)，传值忽略括号内内容，如您使用的ERP不在列表中，请联系客服 |

  #### 返回示例

  ```json
  {
    "id": 11834,
    "SKU": "abc222986441",
    "barCode": "8000000016",
    "declareEnglishName": "2222",
    "declareChineseName": "1111",
    "description": "1111",
    "declareValue": "111.00",
    "weight": "11.00",
    "width": "10.00",
    "height": "10.00",
    "length": "10.00",
    "platformSKU": "2344353455",
    "hsCode": "1111",
    "provenance": null,
    "hasBattery": false,
    "state": "enabled",
    "image": null,
    "url": null,
    "category_id": null,
    "user_id": 80000,
    "created_at": "2018-07-20 21:30:28",
    "updated_at": "2019-04-04 10:04:24",
    "deleted_at": null,
    "lower_than": null,
    "imageUrl": null
  }
  ```

  ### 2.7 小包产品库存查询

  #### `Get` /api/v1/commodities/:barCode/stockInfo (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/commodities/{key}/stockInfo?warehouse_id={warehouse_id} \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}"
  ```

  #### 请求参数

  |  Arguments    |     |
  | ------------- | --- |
  | erp_name(required) |至美通合作ERP名称，支持ShopElf(网店精灵), IRBox(赛盒), MBang(马帮), TTool(通途), ECPP(ECPP), DXM(店小秘), 速递管家(SDGJ), ECang(易仓)，传值忽略括号内内容，如您使用的ERP不在列表中，请联系客服 |
  | warehouse_id(optional) | 仓库ID |
  | key(required) | **小包产品条码**或**SKU** |

  #### 返回示例

  ```json
  [
      {
          "id": 21872,
          "SKU": "abc222986441",
          "warehouse_id": 3,
          "totalCount": 0
      },
      {
          "id": 21871,
          "SKU": "abc222986441",
          "warehouse_id": 2,
          "totalCount": 87
      }
  ]
  ```

  ### 2.8 大宗产品库存查询

  #### `Get` /api/v1/bulk-commodities/:barCode/stockInfo (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/bulk-commodities/{key}/stockInfo?warehouse_id={warehouse_id} \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}"
  ```

  #### 请求参数

  |  Arguments    |     |
  | ------------- | --- |
  | erp_name(required) |至美通合作ERP名称，支持ShopElf(网店精灵), IRBox(赛盒), MBang(马帮), TTool(通途), ECPP(ECPP), DXM(店小秘), 速递管家(SDGJ), ECang(易仓)，传值忽略括号内内容，如您使用的ERP不在列表中，请联系客服 |
  | warehouse_id(optional) | 仓库ID |
  | key(required) | **小包产品条码**或**SKU** |

  #### 返回示例

  ```json
  [
      {
          "id": 21872,
          "SKU": "abc222986441",
          "warehouse_id": 3,
          "totalCount": 0
      },
      {
          "id": 21871,
          "SKU": "abc222986441",
          "warehouse_id": 2,
          "totalCount": 87
      }
  ]
  ```

  ### 2.9 小包产品库存批量查询

  #### `Get` /api/v1/commodity-stock-infos (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/commodity-stock-infos?warehouse_id={warehouse_id} \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}"
  ```

  #### 请求参数

  |  Arguments    |     |
  | ------------- | --- |
  | erp_name(required) | 至美通合作ERP名称，支持ShopElf(网店精灵), IRBox(赛盒), MBang(马帮), TTool(通途), ECPP(ECPP), DXM(店小秘), 速递管家(SDGJ), ECang(易仓)，传值忽略括号内内容，如您使用的ERP不在列表中，请联系客服 |
  | warehouse_id(optional) | 仓库ID |

  #### 返回示例

  ```json
  [
      {
          "id": 107925,
          "SKU": "ZIPTO2221111",
          "warehouse_id": 1,
          "totalCount": 0
      },
      {
          "id": 107926,
          "SKU": "ZIPTO1122111322",
          "warehouse_id": 1,
          "totalCount": 0
      },
      {
          "id": 105424,
          "SKU": "ZIPTOtest test",
          "warehouse_id": 1,
          "totalCount": 0
      },
      {
          "id": 115125,
          "SKU": "ZIPTOtest003",
          "warehouse_id": 1,
          "totalCount": 0
      },
      {
          "id": 128025,
          "SKU": "ZIPTOx800000100",
          "warehouse_id": 1,
          "totalCount": 0
      }
  ]
  ```

  ### 2.10 大宗产品库存批量查询

  #### `Get` /api/v1/bulk-commodity-stock-infos (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/bulk-commodity-stock-infos?warehouse_id={warehouse_id} \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}"
  ```

  #### 请求参数

  |  Arguments    |     |
  | ------------- | --- |
  | erp_name(required) | 至美通合作ERP名称，支持ShopElf(网店精灵), IRBox(赛盒), MBang(马帮), TTool(通途), ECPP(ECPP), DXM(店小秘), 速递管家(SDGJ), ECang(易仓)，传值忽略括号内内容，如您使用的ERP不在列表中，请联系客服 |
  | warehouse_id(optional) | 仓库ID |

  #### 返回示例

  ```json
  [
      {
          "id": 107925,
          "SKU": "ZIPTO2221111",
          "warehouse_id": 1,
          "totalCount": 0
      },
      {
          "id": 107926,
          "SKU": "ZIPTO1122111322",
          "warehouse_id": 1,
          "totalCount": 0
      },
      {
          "id": 105424,
          "SKU": "ZIPTOtest test",
          "warehouse_id": 1,
          "totalCount": 0
      },
      {
          "id": 115125,
          "SKU": "ZIPTOtest003",
          "warehouse_id": 1,
          "totalCount": 0
      },
      {
          "id": 128025,
          "SKU": "ZIPTOx800000100",
          "warehouse_id": 1,
          "totalCount": 0
      }
  ]
  ```

  ### 2.11 小包出库单批量查询

  #### `Get` /api/v1/outbound-orders (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/outbound-orders?from={from}&to={to}&warehouse_id={warehouse_id}&orderIds=V800001910937201,O800001923982001 \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}"
  ```

  #### 请求参数

  |  Arguments    |     |
  | ------------- | --- |
  | erp_name(required) | 至美通合作ERP名称，支持ShopElf(网店精灵), IRBox(赛盒), MBang(马帮), TTool(通途), ECPP(ECPP), DXM(店小秘), 速递管家(SDGJ), ECang(易仓)，传值忽略括号内内容，如您使用的ERP不在列表中，请联系客服 |
  | from(optional) | 查询出库单创建日期起始日期 |
  | to(optional) | 查询出库单创建日期截止日期，不填则为今天 |
  | warehouse_id(optional) | 仓库ID |
  | orderIds(optional) | 指定多个出库单订单号，用半角逗号分隔（即：,），最多50个 |

  #### 订单状态
  | 状态值(state) | 释义 |
  | ------------- | --- |
  | draft | 草稿 |
  | waiting_for_sort | 待分拣 |
  | sorting | 分拣中 |
  | sorted | 分拣完成 |
  | uncharged | 未扣费 |
  | finished | 订单完成 |

  #### 返回示例

  ```json
  [
    {
      "id": 1,
      "orderId": "R810001705130001",
      "shipping_channel_key": "USPS_PM_FR_MB_1",
      "tracking_no": null,
      "ref_no": "r1",
      "package_type": "package",
      "state": "draft",
      "type": "residential",
      "weight": 408,
      "remark": null,
      "meta": null,
      "user_id": 81000,
      "batch_id": null,
      "deleted_at": null,
      "created_at": "2017-05-13 03:41:00",
      "updated_at": "2017-05-13 03:44:06",
      "label_fetched": false,
      "label_response": null,
      "actual_weight": null,
      "actual_length": null,
      "actual_width": null,
      "actual_height": null,
      "additional_charges": null,
      "shipping_charge": null,
      "shipping_charge_discount": null,
      "service_charge": null,
      "service_charge_rate": 0.25,
      "fule_charge": null,
      "processing_charge": null,
      "processing_charge_discount": null,
      "packing_charge": null,
      "label_image_url": null,
      "cn22_form_url": null,
      "fule_rate": 0.21,
      "width": "6.70",
      "length": "13.80",
      "height": 2.0999999999999996,
      "prices_table": {
        "items": [
          {
            "name": "运费",
            "base": 15.5,
            "operation": {
              "discount": {
                "value": null,
                "operator": "*"
              }
            },
            "price": 15.5
          },
          {
            "name": "燃油费",
            "base": 12.4,
            "operation": {
              "rate": {
                "value": 0.21,
                "operator": "*"
              }
            },
            "price": 2.6
          },
          {
            "name": "处理费",
            "base": 1,
            "operation": {
              "discount": {
                "value": null,
                "operator": "-"
              }
            },
            "price": 1
          },
          {
            "name": "包材费",
            "base": null,
            "operation": [],
            "price": null
          }
        ],
        "sum": 19.1
      },
      "items": [
        {
          "id": 2,
          "count": 3,
          "orderable_id": 1,
          "orderable_type": "App\\OutboundOrder",
          "commodity_id": 1,
          "state": null,
          "meta": null,
          "created_at": "2017-05-13 03:44:06",
          "updated_at": "2017-05-13 03:44:06",
          "commodity": {
            "id": 1,
            "SKU": "123124134",
            "barCode": "8100000001",
            "declareEnglishName": "iPhone",
            "declareChineseName": "iPhone",
            "description": null,
            "declareValue": "399.00",
            "weight": "136.00",
            "width": "6.70",
            "height": "0.70",
            "length": "13.80",
            "platformSKU": null,
            "hsCode": null,
            "provenance": null,
            "hasBattery": null,
            "state": "enabled",
            "image": "http://oni3m1eq6.bkt.clouddn.com/images/3EBKfyiDmOIiNJDT2Qb3FgjXOVCczcVKACzYOU3D.jpeg",
            "url": null,
            "category_id": null,
            "sorting_count": 0,
            "user_id": 81000,
            "created_at": "2017-05-10 18:13:50",
            "updated_at": "2017-05-10 18:13:50",
            "deleted_at": null,
            "imageUrl": "http://oni3m1eq6.bkt.clouddn.com/http://oni3m1eq6.bkt.clouddn.com/images/3EBKfyiDmOIiNJDT2Qb3FgjXOVCczcVKACzYOU3D.jpeg",
            "totalCount": 3,
            "inventory": null
          }
        }
      ],
      "ship_to": {
        "id": 1,
        "country": "US",
        "contact_name": "Ryan",
        "phone": null,
        "fax": null,
        "email": null,
        "company_name": null,
        "street1": "whatever",
        "street2": null,
        "street3": null,
        "city": "whatever",
        "state": "illaoi",
        "postal_code": "10000",
        "orderable_id": 1,
        "orderable_type": "App\\OutboundOrder",
        "created_at": "2017-05-13 03:41:00",
        "updated_at": "2017-05-13 03:41:00"
      }
    }
  ]
  ```

  ### 2.12 大宗出库单批量查询

  #### `Get` /api/v1/bulk-outbound-orders (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/bulk-outbound-orders?from={from}&to={to}&warehouse_id={warehouse_id}&orderIds=V800001910937201,O800001923982001 \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}"
  ```

  #### 请求参数

  |  Arguments    |     |
  | ------------- | --- |
  | erp_name(required) | 至美通合作ERP名称，支持ShopElf(网店精灵), IRBox(赛盒), MBang(马帮), TTool(通途), ECPP(ECPP), DXM(店小秘), 速递管家(SDGJ), ECang(易仓)，传值忽略括号内内容，如您使用的ERP不在列表中，请联系客服 |
  | from(optional) | 查询出库单创建日期起始日期 |
  | to(optional) | 查询出库单创建日期截止日期，不填则为今天 |
  | warehouse_id(optional) | 仓库ID |
  | orderIds(optional) | 指定多个出库单订单号，用半角逗号分隔（即：,），最多50个 |

  #### 订单状态
  | 状态值(state) | 释义 |
  | ------------- | --- |
  | draft | 草稿 |
  | waiting_for_ship | 等待发货 |
  | uncharged | 未扣费 |
  | finished | 订单完成 |

  #### 返回示例

  ```json
  {}
  ```

  ### 2.13 小包出库单查询

  #### `Get` /api/v1/outbound-orders/:orderId (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/outbound-orders/O810001705220002 \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}"
  ```

  #### 请求参数

  |  Arguments    |     |
  | ------------- | --- |
  | orderId(required) | 出库单订单号 |
  | erp_name(required) | 至美通合作ERP名称，支持ShopElf(网店精灵), IRBox(赛盒), MBang(马帮), TTool(通途), ECPP(ECPP), DXM(店小秘), 速递管家(SDGJ), ECang(易仓)，传值忽略括号内内容，如您使用的ERP不在列表中，请联系客服 |


  #### 返回示例

  ```json
  // 成功查询到出库单，则返回 status code 200
  {
    "id": 6,
    "orderId": "O810001705220002",
    "shipping_channel_key": "USPS_PM",
    "tracking_no": null,
    "ref_no": null,
    "package_type": "package",
    "state": "draft",
    "type": "residential",
    "weight": 136,
    "remark": null,
    "meta": null,
    "user_id": 81000,
    "batch_id": null,
    "deleted_at": null,
    "created_at": "2017-05-22 05:35:04",
    "updated_at": "2017-05-22 05:35:04",
    "label_fetched": false,
    "label_response": null,
    "actual_weight": null,
    "actual_length": null,
    "actual_width": null,
    "actual_height": null,
    "additional_charges": null,
    "shipping_charge": null,
    "shipping_charge_discount": null,
    "service_charge": null,
    "service_charge_rate": 0.25,
    "fule_charge": null,
    "processing_charge": null,
    "processing_charge_discount": null,
    "packing_charge": null,
    "label_image_url": null,
    "cn22_form_url": null,
    "fule_rate": 0.21,
    "width": "6.70",
    "length": "13.80",
    "height": 0.7,
    "prices_table": {
      "items": {
        "0": {
          "name": "运费",
          "base": 8.2,
          "operation": {
            "discount": {
              "value": null,
              "operator": "*"
            }
          },
          "price": 8.2
        },
        "1": {
          "name": "燃油费",
          "base": 6.56,
          "operation": {
            "rate": {
              "value": 0.21,
              "operator": "*"
            }
          },
          "price": 1.38
        },
        "3": {
          "name": "处理费",
          "base": 1,
          "operation": {
            "discount": {
              "value": null,
              "operator": "-"
            }
          },
          "price": 1
        },
        "4": {
          "name": "包材费",
          "base": null,
          "operation": [],
          "price": null
        }
      },
      "sum": 10.58
    },
    "items": [
      {
        "id": 5,
        "count": 1,
        "orderable_id": 6,
        "orderable_type": "App\\OutboundOrder",
        "commodity_id": 1,
        "state": null,
        "meta": null,
        "created_at": "2017-05-22 05:35:04",
        "updated_at": "2017-05-22 05:35:04",
        "commodity": {
          "id": 1,
          "SKU": "123124134",
          "barCode": "8100000001",
          "declareEnglishName": "iPhone",
          "declareChineseName": "iPhone",
          "description": null,
          "declareValue": "399.00",
          "weight": "136.00",
          "width": "6.70",
          "height": "0.70",
          "length": "13.80",
          "platformSKU": null,
          "hsCode": null,
          "provenance": null,
          "hasBattery": null,
          "state": "enabled",
          "image": "http://oni3m1eq6.bkt.clouddn.com/images/3EBKfyiDmOIiNJDT2Qb3FgjXOVCczcVKACzYOU3D.jpeg",
          "url": null,
          "category_id": null,
          "sorting_count": 0,
          "user_id": 81000,
          "created_at": "2017-05-10 18:13:50",
          "updated_at": "2017-05-10 18:13:50",
          "deleted_at": null,
          "imageUrl": "http://oni3m1eq6.bkt.clouddn.com/http://oni3m1eq6.bkt.clouddn.com/images/3EBKfyiDmOIiNJDT2Qb3FgjXOVCczcVKACzYOU3D.jpeg",
          "totalCount": 3,
          "inventory": null
        }
      }
    ],
    "ship_to": {
      "id": 4,
      "country": "US",
      "contact_name": "someone",
      "phone": null,
      "fax": null,
      "email": null,
      "company_name": null,
      "street1": "somewhere",
      "street2": "somewhere",
      "street3": null,
      "city": "somewhere",
      "state": "somewhere",
      "postal_code": "666666",
      "orderable_id": 6,
      "orderable_type": "App\\OutboundOrder",
      "created_at": "2017-05-22 05:35:04",
      "updated_at": "2017-05-22 05:35:04"
    }
  }

  // 若查询失败，则返回 status code 400
  {
    "message": "找不到订单，请重新确认订单号"
  }
  ```

  ### 2.14 大宗出库单查询

  #### `Get` /api/v1/bulk-outbound-orders/:orderId (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/bulk-outbound-orders/B810001705220002 \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}"
  ```

  #### 请求参数

  |  Arguments    |     |
  | ------------- | --- |
  | orderId(required) | 出库单订单号 |
  | erp_name(required) | 至美通合作ERP名称，支持ShopElf(网店精灵), IRBox(赛盒), MBang(马帮), TTool(通途), ECPP(ECPP), DXM(店小秘), 速递管家(SDGJ), ECang(易仓)，传值忽略括号内内容，如您使用的ERP不在列表中，请联系客服 |


  #### 返回示例

  ```json
  // 成功查询到出库单，则返回 status code 200
  {}

  // 若查询失败，则返回 status code 400
  {
    "message": "找不到订单，请重新确认订单号"
  }
  ```

  ### 2.15 创建小包出库单

  #### `POST` /api/v1/outbound-orders (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/outbound-orders \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}" \
  -H "Content-Type: application/json" \
  -X POST \
  -d '{"warehouse_id": "1", "shipping_channel_key":"USPS_PM","consigneeAddress":{"contact_name":"somebody","country":"someCountry","state":"someState","city":"somewhere","street1":"street1Name","street2":"street2Name","postal_code":"666666"},"items":[{"key":"1","count":1}]}'
  ```

  #### 请求参数

  |  Arguments    | 数据格式    |     |
  | ------------- | --- |--- |
  | warehouse_id(required) |string  | 仓库ID |
  | shipping_channel_key(required) |string  |渠道信息的key值 |
  | erp_name(required) |string  |至美通合作ERP名称，支持ShopElf(网店精灵), IRBox(赛盒), MBang(马帮), TTool(通途), ECPP(ECPP), DXM(店小秘), 速递管家(SDGJ), ECang(易仓)，传值忽略括号内内容，如您使用的ERP不在列表中，请联系客服 |
  | erp_order_id(required) |string  |ERP内该订单唯一ID |
  | ref_no(optional) |string  |参考号 |
  | is_package(optional) |int | 是否使用包材，0：不使用包材，1：使用包材 |
  | shop_name(optional) |string  |店铺名 |
  | remark(optional) |string  |订单备注 |
  | consigneeAddress(required) |stringified json object  |订单地址信息，json对象的keys为：contact_name(\*), country(\*), phone, state(\*), city(\*), street1(\*), street2, postal_code(\*)。（星号为必填项） |
  | items(required) |stringified json array object  | 订单包含的小包产品信息，为一个数组，每个数组对象包含：key(\*) 产品ID，count(\*) 订单中产品数量|

  #### 返回示例

  ```json
  // 创建成功返回status code 200和true
  {
    "orderId": "O810001705220002"
  }

  // 创建失败返回status code 400和错误信息
  {
    "message": "创建失败"
  }
  ```

  ### 2.16 创建大宗出库单

  #### `POST` /api/v1/bulk-outbound-orders (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/bulk-outbound-orders \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}" \
  -H "Content-Type: application/json" \
  -X POST \
  -d '{"warehouse_id":1,"erp_name":"ERP-DEMO","boxes":[{"items":[{"id":9,"count":1}],"tracking_no":"20201022005001","label_image_base64":"base64encode file"},{"items":[{"id":9,"count":1}],"tracking_no":"20201022005002","label_image_base64":"base64encode file"}],"order_meta":{"poNumber":"CS123123123"},"type":"wayfair"}'
  ```

  #### 请求参数

  |  Arguments    | 数据格式    |     |
  | ------------- | --- |--- |
  | warehouse_id(required) |string  | 仓库ID |
  | erp_name(required) |string  |至美通合作ERP名称，支持ShopElf(网店精灵), IRBox(赛盒), MBang(马帮), TTool(通途), ECPP(ECPP), DXM(店小秘), 速递管家(SDGJ), ECang(易仓)，传值忽略括号内内容，如您使用的ERP不在列表中，请联系客服 |
  | erp_order_id(required) |string  |ERP内该订单唯一ID |
  | type(required) |string  |大宗订单类型，只支持wayfair |
  | boxes(required) |stringified json array object  | 订单包含的分箱信息，为一个数组，每个数组对象包含：items(\*) 大宗产品信息数组，包含的对象见下表，tracking_no(\*) 箱子对应的Tracking，label_image_base64(\*) Tracking对应的Label图片，使用base64编码|
  | packing_slip_base64(optional) |string  |大宗订单的箱唛图片，使用base64编码 |
  | order_meta(optional) |stringified json object  |wayfair订单号，json对象的key为：poNumber(\*) （星号为必填项） |

  |  Arguments    | 数据格式    |     |
  | ------------- | --- |--- |
  | id(required) |string  | 大宗产品ID |
  | count(required) |string  | 大宗产品对应的数量 |

  #### 返回示例

  ```json
  // 创建成功返回status code 200和true
  {
    "orderId": "B810001705220002"
  }

  // 创建失败返回status code 400和错误信息
  {
    "message": "创建失败"
  }
  ```

  ### 2.17 确认大宗出库单

  #### `POST` /api/v1/bulk-outbound-orders/update-tracking (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/bulk-outbound-orders/update-tracking \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}" \
  -H "Content-Type: multipart/form-data; boundary=some-random-strings" \
  -X POST \
  -F 'tracking_no=1234567890'
  -F 'label_image=path/to/label/image'
  -F 'packing_slip=path/to/packing_slip'
  ```

  #### 请求参数

  |  Arguments    | 数据格式    |     |
  | ------------- | --- |--- |
  | tracking_no(required) |string  | Tracking Number，用来明确所上传label的订单归属 |
  | label_image(required) |file  |label文件 |
  | packing_slip(optional) |file  |箱唛文件 |

  #### 返回示例

  ```json
  // 创建成功返回status code 200
  // 创建失败返回status code 400和错误信息
  {
    "message": "确认失败"
  }
  ```

  ### 2.18 创建小包虚拟仓出库单

  #### `POST` /api/v1/outbound-direct-orders (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/outbound-direct-orders \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}" \
  -H "Content-Type: application/json" \
  -X POST \
  -d '{"warehouse_id": "1", "weight": "1000", "package_type":"package","shipping_channel_key":"USPS_PM","consigneeAddress":{"contact_name":"somebody","country":"someCountry","state":"someState","city":"somewhere","street1":"street1Name","street2":"street2Name","postal_code":"666666"}}'
  ```

  #### 请求参数

  |  Arguments    | 数据格式    |     |
  | ------------- | --- |--- |
  | warehouse_id(required) |string  | 仓库ID |
  | weight(required) |string  | 产品重量，单位为克 |
  | shipping_channel_key(required) |string  |渠道信息的key值 :DHL_EC_Expedited, DHL_EC_Expedited_Max, DHL_EC_Expedited_PLUS, ZIPTO_LTWT(重量限制1lb以下), ZIPTO_PS(重量限制1lb以上) |
  | erp_name(required) |string  |至美通合作ERP名称，支持ShopElf(网店精灵), IRBox(赛盒), MBang(马帮), TTool(通途), ECPP(ECPP), DXM(店小秘), 速递管家(SDGJ), ECang(易仓)，传值忽略括号内内容 |
  | erp_order_id(required) |string  |ERP内该订单唯一ID |
  | ref_no(optional) |string  |参考号 |
  | shop_name(optional) |string  |店铺名 |
  | remark(optional) |string  |订单备注 |
  | sku_info |string  |SKU信息  |
  | consigneeAddress(required) |stringified json object  |订单地址信息，json对象的keys为：contact_name(\*), country(\*), phone, state(\*), city(\*), street1(\*), street2, postal_code(\*)。（星号为必填项） |

  #### 返回示例

  ```json
  // 创建成功返回status code 200和true
  {
  "orderId": "V810011807250013",
  "lable_image_url": "http://lable_image_url",
  "tracking_no": "1Z14XF860394178417"
  }

  // 创建失败返回status code 400和错误信息
  {
  "message": "创建失败"
  }
  ```

  ### 2.19 取消小包出库单

  #### `POST` /api/v1/cancel-orders (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/cancel-orders \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}" \
  -H "Content-Type: application/json" \
  -X POST \
  -d '{"orderIds":["O890011810130007", "O890011810130008"]}'
  ```

  #### 请求参数

  |  Arguments    | 数据格式    |     |
  | ------------- | --- |--- |
  | orderIds(required) |stringified json array object  | 出库单订单号列表，为一个数组，支持小包出库单（O开头）以及虚拟仓出库单（V开头）|

  #### 返回示例

  ```json
  // 创建成功返回status code 200和true
  {
    "message": "取消成功",
    "orderIds": [
        "O890011810130007",
        "O890011810130008"
    ]
  }

  // 创建失败返回status code 400和错误信息
  {
  "message": "取消失败"
  }
  ```

  ### 2.20 运费计算器

  #### `POST` /api/v1/shipping-charge-calculate (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/shipping-charge-calculate \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}" \
  -H "Content-Type: application/json" \
  -X POST \
  -d '{
        "country_code": "US",
        "postal_code":"60632",
        "state":"IL",
        "weight":"10",
        "length":"10",
        "width":"10",
        "height":"10"
      }'
  ```

  #### 请求参数

  |  Arguments    | 数据格式    |     |
  | ------------- | --- |--- |
  | country_code(required) | string |目的地国家代码|
  | postal_code(required) |string  |目的地邮编 |
  | state(required) |string  |目的地洲 |
  | weight(required) |string  |重量（g） |
  | length(required) |string  |长 (cm) |
  | width(required)  |string  |宽 (cm) |
  | height(required) |string  |高 (cm) |

  #### 返回示例

  ```json
  // 创建成功返回status code 200和true
  [
    {
      "name": "USPS_FC_PACKAGE",
      "ename": "United State Postal Service",
      "price": 2.61,
      "errors": ""
    },
    {
      "name": "USPS_FC_LETTER",
      "ename": "United State Postal Service",
      "price": null,
      "errors": "不适用"
    },
    {
      "name": "USPS_PM",
      "ename": "USPS Priority Mail",
      "price": 7.44,
      "errors": ""
    },
    {
      "name": "USPS_PM_FR_Env",
      "ename": "United State Postal Service",
      "price": 5.95,
      "errors": ""
    },
    {
      "name": "USPS_PM_FR_MB_1",
      "ename": "United State Postal Service",
      "price": 15.5,
      "errors": ""
    },
    {
      "name": "USPS_PM_FR_MB_2",
      "ename": "United State Postal Service",
      "price": 15.5,
      "errors": ""
    },
    {
      "name": "USPS_PM_FR_LB",
      "ename": "United State Postal Service",
      "price": 17.05,
      "errors": ""
    },
    {
      "name": "UPS_Grd",
      "ename": "UPS Ground",
      "price": "9.58",
      "errors": ""
    },
    {
      "name": "UPS_Expedited_Mail_Innovation_Exp",
      "ename": "UPS Expedited Mail Innovation Exp",
      "price": 21.23,
      "errors": ""
    },
    {
      "name": "UPS_Expedited_Mail_Innovation_Exp+",
      "ename": "UPS Expedited Mail Innovation Exp+",
      "price": 21.23,
      "errors": ""
    },
    {
      "name": "DHL_EC_Ground",
      "ename": "DHL eCommerce Ground",
      "price": null,
      "errors": "不适用"
    },
    {
      "name": "DHL_EC_Ground_PLUS",
      "ename": "DHL eCommerce Ground PLUS",
      "price": 17.29,
      "errors": ""
    },
    {
      "name": "DHL_EC_Expedited",
      "ename": "DHL eCommerce Expedited",
      "price": null,
      "errors": "不适用"
    },
    {
      "name": "DHL_EC_Expedited_PLUS",
      "ename": "DHL eCommerce Expedited Plus",
      "price": null,
      "errors": "不适用"
    },
    {
      "name": "DHL_EC_Expedited_Max",
      "ename": "DHL eCommerce Expedited Max",
      "price": 13.63,
      "errors": ""
    },
    {
      "name": "FedEx",
      "ename": "FedEx",
      "price": 12.49,
      "errors": ""
    }
  ]

  // 创建失败返回status code 400和错误信息
  {
  "message": "请求失败"
  }
  ```

  ### 2.21 获取出库单物流状态

  #### `POST` /api/v1/outbound-orders/get-tracking-status (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://portal.zipto.cn/api/v1/outbound-orders/get-tracking-status \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}" \
  -H "Content-Type: application/json" \
  -X POST \
  -d '{"track_id":"92612902407897006002551","shipping_channel_key":"ZIPTO_PS"}'
  ```

  #### 请求参数

  |  Arguments    | 数据格式    |     |
  | ------------- | --- |--- |
  | track_id(required) | string |tracking id|
  | shipping_channel_key(required) |string  |渠道信息的key值 :DHL_EC_Expedited, DHL_EC_Expedited_Max, ZIPTO_LTWT,ZIPTO_PS, ZIPTO_EXP_PLUS,ZIPTO_EXP, USPS_PM|

  #### 返回示例

  ```json
  // 创建成功返回status code 200和true
  {
  "delivery_description": "Your item was picked up by a shipping partner at 8:03 pm on March 19, 2019 in CHICAGO, IL 60632. This does not indicate receipt by the USPS or the actual mailing date.",
  "delivery_status": "途中"
  }

  // 创建失败返回status code 400和错误信息
  {
  "message": "失败"
  }
  ```
  @endmarkdown

</article>
</body>
</html>
