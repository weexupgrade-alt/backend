# 至美通后台 2.0 接口文档

## 流程描述

### 1 权限

1. 每个角色可以针对具体的仓库单独设置权限；
2. 每个角色可以设置不关联仓库的，归属于该角色的客户；
3. 具备某仓库的权限，使得该角色可对该仓库范围内的数据进行操作；如查看归属本仓库的订单；
4. 某类权限组下的「完整数据访问」指可以访问该仓库下该权限组对应的所有数据；如果未勾选「完整数据访问」，则该角色只能访问该仓库下「归属该角色的客户」的数据。
5. 客户、小包产品、大宗产品不关联仓库；具备某仓库某类数据的权限（如一件代发）使得该仓库获得查看该类数据所关联的客户或产品数据的权限；即「仓库客户数据访问」与「仓库产品数据访问」；
6. 某仓库下某个权限组的「完整数据访问」权限勾选与否，决定了该仓库该权限组的数据可被该角色访问的范围；
7. 某仓库下某个权限组的「仓库客户数据访问」与「仓库产品数据访问」权限勾选与否，决定了该仓库该权限组的数据所关联的客户与产品信息是否可被该角色访问；
   1. 如果「客户、小包产品、大宗产品」权限组的「完整数据访问」被勾上，则忽视所有权限组中「仓库客户数据访问」与「仓库产品数据访问」权限的勾选结果。
   2. 如果「客户、小包产品、大宗产品」权限组的「完整数据访问」未勾选，且其他权限组中「仓库客户数据访问」与「仓库产品数据访问」也未勾选，则「客户、小包产品、大宗产品」权限组的数据按照客户归属筛选。

### 2 大宗订单

1. CLIENT端；客户创建大宗订单，创建完成后默认为`draft`草稿状态（`POST` /bulk-service/outbound-orders）。
2. CLIENT端；客户在大宗订单列表找到草稿状态的订单，点确认（`PATCH` /bulk-service/outbound-orders/{id}/change-state?event=confirm）。
   1. ve或wayfair类型的订单，直接从`draft`变为`waiting_for_ship`；即没有分箱以及获取label的过程；这也是为啥创建这种类型的订单的时候，表单的单位是箱Box，而不是发货信息Delivery；
   2. 非ve或wayfair类型的订单
      1. round(货物总数/SKU数) < 3；订单状态由`draft`变为`waiting_for_sub_box`等待分箱；
      2. 不满足上述`<3`的要求，则触发自动分箱；订单状态由`draft`变为`waiting_for_confirm_sub_box`；
         1. 如果客户确认分箱；订单状态变为`waiting_for_packing_slip`等待上传箱唛；（`PATCH` /bulk-service/outbound-orders/{id}/change-state?event=confirm-sub-box）
         2. 如果客户请求重新分箱；订单状态变为`waiting_for_sub_box`等待分箱；（`PATCH` /bulk-service/outbound-orders/{id}/change-state?event=revert-sub-box）
3. HOST端；如果大宗订单处于`waiting_for_sub_box`状态；手动为客户完成分箱（`GET` /admin/bulk-delivery-boxes/create?order_id={bulk-outbound-order-id}
   1. 手动添加或删除箱子，向箱子里添加货物并保存（`POST` /admin/bulk-delivery-boxes?delivery_id={bulk-outbound-order-delivery-id}）
   2. 确认完成分箱；订单状态变为`waiting_for_confirm_sub_box`（`POST` /admin/bulk-outbound-orders/{bulk-outbound-order-id}/sub-box）；
   3. 如果客户确认分箱；订单状态变为`waiting_for_packing_slip`；
   4. 如果客户请求重新分箱；订单状态变为`waiting_for_sub_box`；HOST重复手动分箱的过程，直到客户确认分箱结果；
4. CLIENT端；如果大宗订单处于`waiting_for_packing_slip`状态；显示上传箱唛按钮；打开（`GET` /bulk-service/outbound-orders/{bulk-outbound-order-id}/upload-packing-slip）
5. CLIENT端：在上传箱唛页面，点击上传箱唛；选择使用的发货渠道（UPS_GRD、FedEx_GRD、卡车、自提）；选择卡车需要多上传一个提货单；选择所有渠道都必须上传箱唛；
   1. 保存箱唛（`PATCH` /bulk-service/outbound-order-deliveries/{bulk-outbound-order-delivery-id}/updateSlip）
   2. 确认上传完成（`PATCH` /bulk-service/outbound-orders/{bulk-outbound-order-id}/change-state?event=confirm-packing-slip）；订单状态改为`waiting_for_tracking`
   3. 如果该订单每一个发货信息，其渠道要么是UPS_GRD或FedEx_GRD，要么是自提且每一个箱子都填了Tracking；
      1. UPS_GRD或FedEx_GRD渠道调用接口，自动获取Tracking，
      2. 订单状态改为`waiting_for_ship`；
   4. 如果`上述第3条`不满足；订单保持在`waiting_for_tracking`；等待HOST补充Tracking；
6. HOST端；如果大宗订单处于`waiting_for_tracking`状态；HOST可以选择获取Tracking的方式；
   1. 自动获取Tracking（`POST` /admin/bulk-outbound-orders/{bulk-outbound-order-id}/get-label）；
   2. 手动填写Tracking（`POST` /admin/bulk-outbound-order-delivery-boxes/{bulk-outbound-order-delivery-box-id}/upload-tracking）
   3. 确认Tracking获取完成（`PATCH` /admin/bulk-outbound-orders/{bulk-outbound-order-id}/change-state?event=confirm-tracking）；订单状态改为`waiting_for_ship`
7. HOST端：如果大宗订单处于`waiting_for_ship`状态；HOST可以补充一些附加费用；也可以选择确认发货（`PATCH` /admin/bulk-outbound-orders/{bulk-outbound-order-id}/change-state?event=confirm-ship）；执行确认发货的同时会执行扣费操作；
   1. 扣费成功，订单状态改为`finished`
   2. 扣费失败，订单状态改为`uncharged`

### 3 退仓计划

1. （可选）CLIENT端；客户创建退仓计划，每个计划可包含多个箱子，每个箱子对应一个Tracking；创建完成后默认为草稿`draft`状态（`POST` /return-plan/return-plan-entries）;
   1. （可选）含不可售条码：勾选时，该退仓计划只允许创建1个箱子；
   2. （可选）卡车发货：勾选时，该退仓计划只允许创建1个箱子；
   3. （可选）维修检测：勾选时，该退仓计划每个箱子之允许有1种SKU；
2. CLIENT端；客户确认，退仓计划状态变为`confirmed`（`PATCH` /return-plan-entries/{return-plan-entry-id}/confirm）
3. HOST端；输入箱子对应的Tracking，并检查其是否符合规格要求；（`GET` /admin/return-plan-entries/search?query1=&query2=）。
   1. 返回内容有两种情况；
      1. 查到该箱包含的货物信息以及关联的退仓计划信息；
         1. Tracking已扫过，返回状态422以及错误信息
         2. 整个退仓计划都已扫描完成，即其包含的所有箱子Tracking都扫过了，返回状态422以及错误信息
         3. 箱子以及退仓计划的状态都正常，返回查到的货物与退仓计划；**「3.3.1.1.3」**
      2. 没查到对应的Tracking或退仓计划，返回状态200但是数据为空；**「3.3.1.2」**
   2. Tracking的规格要求：
      1. DHL: PAGM开头
      2. AMAZON：TBA开头，15位
      3. UPS_GRD: 1Z开头，18位
      4. USPS/类USPS: 420开头，30位，截取后22位
      5. FedEx_GRD: 34位截后12位
      6. FedEx_GRD: 22位长截后15位
      7. 卡车公司: 纯数字，长度不定，多为10位以内
   3. Tracking的部分规格要求会做截取，截取产生的新Tracking和原Tracking一起提交后端，即query1与query2，因为实际贴包裹上的Tracking有可能是截取前完整的，也可能是截取后的，这不可控，两个都查一下
   4. disable条码输入框的条件：
      1. 查询Tracking返回值满足「3.3.1.1.3」（上面加粗），且退仓计划中`is_check_repair`为true，即勾选了维修检测；
      2. Tracking不符合规格且查询Tracking返回值满足「3.3.1.2」（上面加粗）时，disable条码输入框
4. HOST端；扫描产品条码，确认实到的产品数量（维修检测无扫描条码步骤）；如果扫描的条码不存在，则置入`unExistBarcodes`参数，这些货物会放入异常货物的列表，走异常货物的处理流程。
5. HOST端；如果产品是第一次被退仓扫描扫到，允许修改产品的长宽高、重量信息；
6. HOST端；如果勾选了是否卡车`isTruck`或优先入库`isInboundFirst`，则这两个参数置为true即可；这两个参数只影响计费，和前端交互没啥关系；
7. HOST端；产品条码、尺寸、重量、数量确认无误后提交扫描完成；（`PATCH` /admin/return-plan-entries/warehouse）
   1. 如果Tracking已占用`储位`，返回状态422以及错误信息
   2. 如果Tracking已在某个退仓计划的某个箱子中存在；
      1. 该箱子状态不是`waiting_check`或该箱子对应的退仓计划状态不是`confirmed`也不是`checking`，返回状态422以及错误信息
      2. 增加库存；占用储位；
      3. 该箱子改状态为`checked`；如果是该退仓计划的第一个箱子，则该退仓计划状态改为`checking`；
      4. 执行扣费；
   3. 如果Tracking不存在于任何退仓计划中；
      1. 增加库存；占用储位；
      2. 使用传入的参数，创建退仓计划，且该退仓计划包含的箱数为1；在该退仓计划下创建箱子；
      3. 该箱子改状态为`checked`；如果是该退仓计划的第一个箱子，则该退仓计划状态改为`checking`；
      4. 执行扣费；

## 数据统计

### 1 小包发货

#### 1.1 产品

`GET` http://{内网IP}/api/v1/commodities

| 参数         | 是否必填 | 备注   |
| ------------ | -------- | ------ |
| user_id      | 否       | 客户ID |
| warehouse_id | 否       | 仓库ID |

```json
{
    "code": 0,
    "message": "success",
    "data": {
        "result": {
            "ServicedDays": 1212,
            "SKUCount": 18170,
            "DisabledSKUCount": 325,
            "EnabledSKUCount": 17845,
            "StorageCount": 188627,
            "VolumeSum": 306683.1167855115,
            "WeightSum": 222191.58586999928,
            "LastShippedCountIn30Days": 5658,
            "LastShippedCountOut180Days": 9105,
            "LastShippedCountOut365Days": 3407
        },
        "paginator": {
            "page": 0,
            "per_page": 0,
            "offset": 0,
            "total_entries_size": 0,
            "current_entries_size": 0,
            "total_pages": 0
        }
    }
}
```

#### 1.2 头程

`GET` http://{内网IP}/api/v1/warehouse_entries

| 参数         | 是否必填 | 备注   |
| ------------ | -------- | ------ |
| user_id      | 否       | 客户ID |
| warehouse_id | 否       | 仓库ID |

```json
{
    "code": 0,
    "message": "success",
    "data": {
        "result": {
            "EntryCount": 4065,
            "EntryOnShelvesCount": 1970,
            "SKUCount": 84087,
            "SKUOnShelvesCount": 58082,
            "CommodityCount": 41648,
            "CommodityOnShelvesCount": 37930,
            "SKUAverage": 29.483248730964466,
            "CommodityAverage": 19.253807106598984
        },
        "paginator": {
            "page": 0,
            "per_page": 0,
            "offset": 0,
            "total_entries_size": 0,
            "current_entries_size": 0,
            "total_pages": 0
        }
    }
}
```



#### 1.3 订单

`GET` http://{内网IP}/api/v1/outbound_orders

| 参数         | 是否必填 | 备注   |
| ------------ | -------- | ------ |
| user_id      | 否       | 客户ID |
| warehouse_id | 否       | 仓库ID |

```json
{
    "code": 0,
    "message": "success",
    "data": {
        "result": {
            "OrderCount": 512538,
            "OrderCountThisYear": 36060,
            "OrderCountEveryYearMonth": {
                "2017年": {
                    "10月": 6841,
                    "11月": 8432,
                    "12月": 9212,
                    "5月": 2812,
                    "6月": 5389,
                    "7月": 6006,
                    "8月": 6198,
                    "9月": 5878
                },
                "2018年": {
                    "10月": 13588,
                    "11月": 21985,
                    "12月": 36509,
                    "1月": 9222,
                    "2月": 9753,
                    "3月": 11413,
                    "4月": 10054,
                    "5月": 9853,
                    "6月": 11441,
                    "7月": 10687,
                    "8月": 10691,
                    "9月": 12007
                },
                "2019年": {
                    "10月": 18907,
                    "11月": 19936,
                    "12月": 25686,
                    "1月": 28605,
                    "2月": 20012,
                    "3月": 23576,
                    "4月": 23575,
                    "5月": 21612,
                    "6月": 24514,
                    "7月": 22067,
                    "8月": 12567,
                    "9月": 17450
                },
                "2020年": {
                    "1月": 23438,
                    "2月": 12622
                }
            },
            "OrderCountEveryMonthAverage": {
                "10月": 13112,
                "11月": 16784.333333333332,
                "12月": 23802.333333333332,
                "1月": 20421.666666666668,
                "2月": 14129,
                "3月": 17494.5,
                "4月": 16814.5,
                "5月": 11425.666666666666,
                "6月": 13781.333333333334,
                "7月": 12920,
                "8月": 9818.666666666666,
                "9月": 11778.333333333334
            },
            "OrderCountThisYearEveryMonth": {
                "1月": 23438,
                "2月": 12622
            },
            "WeightSum": 479067.3680000228,
            "WeightSumThisYear": 37133.72080000044,
            "WeightEveryYearMonth": {
                "2017年": {
                    "10月": 1735.5040000000033,
                    "11月": 2732.1770000000097,
                    "12月": 3237.4520000000143,
                    "5月": 500.99000000000046,
                    "6月": 1071.6499999999955,
                    "7月": 1305.814999999992,
                    "8月": 66168.12599999997,
                    "9月": 26073.242999999915
                },
                "2018年": {
                    "10月": 4727.911000000018,
                    "11月": 8006.659000000064,
                    "12月": 16439.121999999843,
                    "1月": 2925.3240000000055,
                    "2月": 2304.7039999999924,
                    "3月": 6752.830999999979,
                    "4月": 7666.9509999999955,
                    "5月": 7322.915000000025,
                    "6月": 8620.571999999996,
                    "7月": 4948.1300000000365,
                    "8月": 3490.7779999999866,
                    "9月": 4810.819999999976
                },
                "2019年": {
                    "10月": 25637.633000000627,
                    "11月": 23287.801300000403,
                    "12月": 28773.190400000163,
                    "1月": 18837.244999999897,
                    "2月": 13848.484999999786,
                    "3月": 13252.644999999959,
                    "4月": 18267.12799999991,
                    "5月": 20782.741999999926,
                    "6月": 33786.26599999988,
                    "7月": 20395.89799999974,
                    "8月": 19391.488999999852,
                    "9月": 24831.45050000032
                },
                "2020年": {
                    "1月": 25422.300800000572,
                    "2月": 11711.420000000107
                }
            },
            "WeightEveryMonthAverage": {
                "10月": 10700.34933333355,
                "11月": 11342.212433333492,
                "12月": 16149.921466666674,
                "1月": 15728.289933333494,
                "2月": 9288.202999999963,
                "3月": 10002.737999999968,
                "4月": 12967.039499999952,
                "5月": 9535.548999999985,
                "6月": 14492.82933333329,
                "7月": 8883.280999999923,
                "8月": 29683.464333333275,
                "9月": 18571.837833333404
            },
            "WeightThisYearEveryMonth": {
                "1月": 25422.300800000572,
                "2月": 11711.420000000107
            },
            "OrderCountUnder1Pound": 420172,
            "OrderCountThisYearUnder1Pound": 30897,
            "PackingCount": 21466,
            "PackingCountThisYear": 3849,
            "ShippingChargeSum": 2175652.981000072,
            "ShippingChargeSumThisYear": 179218.52000000278,
            "PackingChargeSum": 13524.050000004592,
            "PackingChargeSumThisYear": 1943.849999999865,
            "HandlerChargeSum": 289624.5499992527,
            "HandlerChargeSumThisYear": 25285.349999985585,
            "TagChargeSum": 0,
            "TagChargeSumThisYear": 0,
            "TotalChargeSum": 2485721.8309989474,
            "TotalChargeSumThisYear": 206452.72000000274,
            "OrderServicedDays": 1212,
            "OrderSKUCount": 274327,
            "WeightAverage": 0.9346962917871899,
            "OrderAverageEveryDay": 422.88613861386136,
            "SKUAverageEveryDay": 226.3424092409241
        },
        "paginator": {
            "page": 0,
            "per_page": 0,
            "offset": 0,
            "total_entries_size": 0,
            "current_entries_size": 0,
            "total_pages": 0
        }
    }
}
```

### 2 大宗发货

#### 2.1 产品

`GET` http://{内网IP}/api/v1/bulk_commodities

| 参数         | 是否必填 | 备注   |
| ------------ | -------- | ------ |
| user_id      | 否       | 客户ID |
| warehouse_id | 否       | 仓库ID |

```json
{
    "code": 0,
    "message": "success",
    "data": {
        "result": {
            "ServicedDays": 1093,
            "SKUCount": 10906,
            "DisabledSKUCount": 290,
            "EnabledSKUCount": 10616,
            "StorageCount": 233788,
            "StoragePerUserAvearge": 1082.351851851852
        },
        "paginator": {
            "page": 0,
            "per_page": 0,
            "offset": 0,
            "total_entries_size": 0,
            "current_entries_size": 0,
            "total_pages": 0
        }
    }
}
```

#### 2.2 订单

`GET` http://{内网IP}/api/v1/bulk_outbound_orders

| 参数         | 是否必填 | 备注   |
| ------------ | -------- | ------ |
| user_id      | 否       | 客户ID |
| warehouse_id | 否       | 仓库ID |

```json
{
    "code": 0,
    "message": "success",
    "data": {
        "result": {
            "OrderCount": 9161,
            "OrderCountThisYear": 785,
            "PickedSelfCount": 545,
            "PickedSelfCountThisYear": 37,
            "ExpressCount": 917,
            "ExpressCountThisYear": 13,
            "TruckCount": 101,
            "TruckCountThisYear": 4,
            "TrayCount": 370,
            "TrayCountThisYear": 12,
            "PackingCount": 20633,
            "PackingCountThisYear": 0,
            "SKUCount": 13053,
            "SKUCountThisYear": 900,
            "CommodityCount": 393043,
            "CommodityCountThisYear": 11792,
            "ShippingChargeSum": 147519.71000000002,
            "ShippingChargeSumThisYear": 1907.53,
            "PackingChargeSum": 49055.85000000004,
            "PackingChargeSumThisYear": 1609.5,
            "HandlerChargeSum": 62850.869999999995,
            "HandlerChargeSumThisYear": 4126,
            "TagChargeSum": 41052.00000000001,
            "TagChargeSumThisYear": 0,
            "TotalChargeSum": 327328.92999999947,
            "TotalChargeSumThisYear": 11166.23,
            "TotalChargeAverage": 35.7306986136884,
            "TotalChargeAverageThisYear": 14.224496815286624,
            "SKUAverage": 1.4248444492959285,
            "SKUAverageThisYear": 1.1464968152866242,
            "CommodityAverage": 42.90394061783648,
            "CommodityAverageThisYear": 15.021656050955414,
            "ShippedHoursAverage": 156.4445399828031,
            "ShippedHoursAverageThisYear": 119.17774936061382
        },
        "paginator": {
            "page": 0,
            "per_page": 0,
            "offset": 0,
            "total_entries_size": 0,
            "current_entries_size": 0,
            "total_pages": 0
        }
    }
}
```

### 3 退仓仓储

#### 3.1 订单

`GET` http://{内网IP}/api/v1/return_plan_entries

| 参数         | 是否必填 | 备注   |
| ------------ | -------- | ------ |
| user_id      | 否       | 客户ID |
| warehouse_id | 否       | 仓库ID |

```json
{
    "code": 0,
    "message": "success",
    "data": {
        "result": {
            "ServicedDays": 1084,
            "ContainerHoldCount": 1094,
            "ContainerHoldFreeCount": 0,
            "ContainerHoldChargeCount": 1094,
            "ContainerOweFeeCount": 1015,
            "ContainerHoldDaysAverage": 6120.451171875,
            "ContainerHoldDaysAverageThisYear": 3277.014492753623
        },
        "paginator": {
            "page": 0,
            "per_page": 0,
            "offset": 0,
            "total_entries_size": 0,
            "current_entries_size": 0,
            "total_pages": 0
        }
    }
}
```

#### 3.2 仓储

`GET` http://{内网IP}/api/v1/bulk_warehouse_storages

| 参数         | 是否必填 | 备注   |
| ------------ | -------- | ------ |
| user_id      | 否       | 客户ID |
| warehouse_id | 否       | 仓库ID |

```json
{
    "code": 0,
    "message": "success",
    "data": {
        "result": {
            "ContainerCount": 3538,
            "ContainerEmptyCount": 1320,
            "ContainerHoldCount": 2218,
            "ContainerValidOrderCount": 223
        },
        "paginator": {
            "page": 0,
            "per_page": 0,
            "offset": 0,
            "total_entries_size": 0,
            "current_entries_size": 0,
            "total_pages": 0
        }
    }
}
```

### 4 客户欠费账单

#### 4.1 账单

`GET` http://{内网IP}/api/v1/user_bills

| 参数    | 是否必填 | 备注                                                         |
| ------- | -------- | ------------------------------------------------------------ |
| user_id | 否       | 客户ID                                                       |
| type    | 否       | 账单类型（欠费账单数TOP：count_top、欠费账单时长TOP：duration_top） |

```json
{
    "code": 0,
    "message": "success",
    "data": {
        "result": [
            {
                "UserID": 81172,
                "BillCount": 11721,
                "OweFeeSum": 35554.63000000029,
                "OweFeeDaysMax": 662,
                "ContainerHoldCount": 0
            },
            {
                "UserID": 81132,
                "BillCount": 4961,
                "OweFeeSum": 4205.5,
                "OweFeeDaysMax": 371,
                "ContainerHoldCount": 0
            },
            {
                "UserID": 80096,
                "BillCount": 4117,
                "OweFeeSum": 3824.9000000000024,
                "OweFeeDaysMax": 465,
                "ContainerHoldCount": 0
            },
            {
                "UserID": 81297,
                "BillCount": 3865,
                "OweFeeSum": 2334,
                "OweFeeDaysMax": 630,
                "ContainerHoldCount": 0
            }
        ],
        "paginator": {
            "page": 0,
            "per_page": 0,
            "offset": 0,
            "total_entries_size": 0,
            "current_entries_size": 0,
            "total_pages": 0
        }
    }
}
```

### 5 客户经理业绩

#### 5.1 业绩

`GET` http://{内网IP}/api/v1/sales_performances

| 参数     | 是否必填 | 备注                                                       |
| -------- | -------- | ---------------------------------------------------------- |
| duration | 是       | 统计周期，默认日（年：year、月：month、周：week、日：day） |

```json
{
    "code": 0,
    "message": "success",
    "data": {
        "result": [
            {
                "total_charge": 161481.589999988,
                "total_commodity_count": 41526,
                "started_at": "2020-01-01T00:37:32.972633Z",
                "ended_at": "2020-01-31T23:46:24.51054Z"
            },
            {
                "total_charge": 166422.55000000133,
                "total_commodity_count": 43418,
                "started_at": "2019-12-02T15:25:46.322957Z",
                "ended_at": "2019-12-31T23:30:01Z"
            },
            {
                "total_charge": 86614.82999999648,
                "total_commodity_count": 23656,
                "started_at": "2020-02-01T04:01:43Z",
                "ended_at": "2020-02-21T07:05:38Z"
            },
            {
                "total_charge": 140585.21199999723,
                "total_commodity_count": 44756,
                "started_at": "2019-11-01T00:18:42.340413Z",
                "ended_at": "2019-11-30T22:56:18.977272Z"
            },
            {
                "total_charge": 104064.47399999545,
                "total_commodity_count": 28991,
                "started_at": "2019-09-02T14:23:38Z",
                "ended_at": "2019-09-30T23:59:50Z"
            },
            {
                "total_charge": 124617.53499999561,
                "total_commodity_count": 39806,
                "started_at": "2019-10-01T00:00:07Z",
                "ended_at": "2019-10-31T22:59:16.363814Z"
            }
        ],
        "paginator": {
            "page": 0,
            "per_page": 0,
            "offset": 0,
            "total_entries_size": 0,
            "current_entries_size": 0,
            "total_pages": 0
        }
    }
}
```

### 6 客户经理提成

#### 6.1 业务流水

`GET` http://{内网IP}/api/v1/profit_statements

```json
{
    "code": 0,
    "message": "success",
    "data": {
        "result": [
            {
                "id": 16,
                "admin_user_id": 28,
                "user_id": 81521,
                "in_amount": 206.29600000000488,
                "out_amount": 0,
                "before_amount": 89.125,
                "after_amount": 295.4210000000049,
                "created_at": "2020-02-16T03:18:13.696309Z",
                "updated_at": "2020-02-16T03:18:13.696309Z"
            },
            {
                "id": 15,
                "admin_user_id": 28,
                "user_id": 81294,
                "in_amount": 6,
                "out_amount": 0,
                "before_amount": 83.125,
                "after_amount": 89.125,
                "created_at": "2020-02-16T03:18:13.692609Z",
                "updated_at": "2020-02-16T03:18:13.69261Z"
            },
            {
                "id": 14,
                "admin_user_id": 28,
                "user_id": 81390,
                "in_amount": 83.125,
                "out_amount": 0,
                "before_amount": 0,
                "after_amount": 83.125,
                "created_at": "2020-02-16T03:18:13.689528Z",
                "updated_at": "2020-02-16T03:18:13.689529Z"
            },
            {
                "id": 13,
                "admin_user_id": 26,
                "user_id": 81599,
                "in_amount": 4.9965,
                "out_amount": 0,
                "before_amount": 0,
                "after_amount": 4.9965,
                "created_at": "2020-02-16T03:18:12.541515Z",
                "updated_at": "2020-02-16T03:18:12.541516Z"
            },
            {
                "id": 12,
                "admin_user_id": 15,
                "user_id": 80050,
                "in_amount": 562.880000000013,
                "out_amount": 0,
                "before_amount": 0,
                "after_amount": 562.880000000013,
                "created_at": "2020-02-16T03:18:08.947746Z",
                "updated_at": "2020-02-16T03:18:08.947747Z"
            },
            {
                "id": 11,
                "admin_user_id": 6,
                "user_id": 81210,
                "in_amount": 20.09599999999995,
                "out_amount": 0,
                "before_amount": 220.316,
                "after_amount": 240.41199999999995,
                "created_at": "2020-02-16T03:18:06.922865Z",
                "updated_at": "2020-02-16T03:18:06.922865Z"
            },
            {
                "id": 10,
                "admin_user_id": 6,
                "user_id": 80013,
                "in_amount": 6,
                "out_amount": 0,
                "before_amount": 214.316,
                "after_amount": 220.316,
                "created_at": "2020-02-16T03:18:06.920256Z",
                "updated_at": "2020-02-16T03:18:06.920256Z"
            },
            {
                "id": 9,
                "admin_user_id": 6,
                "user_id": 81192,
                "in_amount": 26.602999999999998,
                "out_amount": 0,
                "before_amount": 187.713,
                "after_amount": 214.316,
                "created_at": "2020-02-16T03:18:06.917855Z",
                "updated_at": "2020-02-16T03:18:06.917855Z"
            },
            {
                "id": 8,
                "admin_user_id": 6,
                "user_id": 81138,
                "in_amount": 0.256,
                "out_amount": 0,
                "before_amount": 187.457,
                "after_amount": 187.713,
                "created_at": "2020-02-16T03:18:06.915569Z",
                "updated_at": "2020-02-16T03:18:06.91557Z"
            },
            {
                "id": 7,
                "admin_user_id": 6,
                "user_id": 81054,
                "in_amount": 0.8959999999999999,
                "out_amount": 0,
                "before_amount": 186.561,
                "after_amount": 187.457,
                "created_at": "2020-02-16T03:18:06.911513Z",
                "updated_at": "2020-02-16T03:18:06.911513Z"
            },
            {
                "id": 6,
                "admin_user_id": 6,
                "user_id": 81220,
                "in_amount": 0.512,
                "out_amount": 0,
                "before_amount": 186.049,
                "after_amount": 186.561,
                "created_at": "2020-02-16T03:18:06.908722Z",
                "updated_at": "2020-02-16T03:18:06.908723Z"
            },
            {
                "id": 5,
                "admin_user_id": 6,
                "user_id": 81163,
                "in_amount": 0.7680000000000001,
                "out_amount": 0,
                "before_amount": 185.281,
                "after_amount": 186.049,
                "created_at": "2020-02-16T03:18:06.906194Z",
                "updated_at": "2020-02-16T03:18:06.906195Z"
            },
            {
                "id": 4,
                "admin_user_id": 6,
                "user_id": 81197,
                "in_amount": 179.76,
                "out_amount": 0,
                "before_amount": 5.521000000000003,
                "after_amount": 185.281,
                "created_at": "2020-02-16T03:18:06.903715Z",
                "updated_at": "2020-02-16T03:18:06.903716Z"
            },
            {
                "id": 3,
                "admin_user_id": 6,
                "user_id": 81190,
                "in_amount": 1.2970000000000002,
                "out_amount": 0,
                "before_amount": 4.224000000000002,
                "after_amount": 5.521000000000003,
                "created_at": "2020-02-16T03:18:06.900116Z",
                "updated_at": "2020-02-16T03:18:06.900116Z"
            },
            {
                "id": 2,
                "admin_user_id": 6,
                "user_id": 81152,
                "in_amount": 0.512,
                "out_amount": 0,
                "before_amount": 3.7120000000000015,
                "after_amount": 4.224000000000002,
                "created_at": "2020-02-16T03:18:06.891489Z",
                "updated_at": "2020-02-16T03:18:06.89149Z"
            },
            {
                "id": 1,
                "admin_user_id": 6,
                "user_id": 81205,
                "in_amount": 3.7120000000000015,
                "out_amount": 0,
                "before_amount": 0,
                "after_amount": 3.7120000000000015,
                "created_at": "2020-02-16T03:18:06.887458Z",
                "updated_at": "2020-02-16T03:18:06.887459Z"
            }
        ],
        "paginator": {
            "page": 0,
            "per_page": 0,
            "offset": 0,
            "total_entries_size": 0,
            "current_entries_size": 0,
            "total_pages": 0
        }
    }
}
```

#### 6.2 流水明细

`GET` http://{内网IP}/api/v1/profit_details

| 参数          | 是否必填 | 备注                                    |
| ------------- | -------- | --------------------------------------- |
| admin_user_id | 是       | 客户经理账号ID                          |
| user_id       | 是       | 客户ID                                  |
| started_at    | 是       | 流水创建日期created_at所在当月第一天    |
| ended_at      | 是       | 流水创建日期created_at所在当月最后一天  |
| ~~export~~    | ~~否~~   | ~~是否导出，留空显示详情，非空导出csv~~ |

```json
{
    "code": 0,
    "message": "success",
    "data": {
        "result": [
            {
                "id": 16,
                "admin_user_id": 28,
                "user_id": 81521,
                "profit_amount": 206.29600000000488,
                "detail_table": {
                    "OutboundOrderCount": 1701,
                    "BulkOutboundOrderCount": 0,
                    "OutboundOrderProfitAmount": 183.7080000000049,
                    "BulkOutboundOrderTagCharge": 0,
                    "BulkWarehouseStorageCharge": 0,
                    "OutboundOrderHandlerCharge": 1020.6000000000272,
                    "BulkOutboundOrderProfitAmount": 22.588,
                    "BulkOutboundOrderHandlerCharge": 32,
                    "BulkOutboundOrderPackingCharge": 32,
                    "BulkOutboundOrderCommodityCount": 1045,
                    "BulkOutboundOrderShippingCharge": 259.76,
                    "BulkWarehouseStorageProfitAmount": 0,
                    "BulkOutboundOrderPickUpSelfCharge": 0,
                    "BulkOutboundOrderTagProfitPercent": 0.26,
                    "BulkWarehouseStorageProfitPercent": 0,
                    "OutboundOrderHandlerProfitPercent": 0.18,
                    "BulkOutboundOrderHandlerProfitPercent": 0.25,
                    "BulkOutboundOrderPackingProfitPercent": 0.05,
                    "BulkOutboundOrderShippingProfitPercent": 0.05,
                    "BulkOutboundOrderPickUpSelfProfitPercent": 0.25
                },
                "planed_at": "2020-02-16T03:18:13.695051Z",
                "created_at": "2020-02-16T03:18:13.695089Z",
                "updated_at": "2020-02-16T03:18:13.69509Z"
            }
        ],
        "paginator": {
            "page": 0,
            "per_page": 0,
            "offset": 0,
            "total_entries_size": 0,
            "current_entries_size": 0,
            "total_pages": 0
        }
    }
}
```

### 7 待统计数据状态

`GET` http://{内网IP}/status

```json
{
    "bulk-commodity": {
        "high": 0,
        "normal": 160
    },
    "bulk-outbound-order": {
        "high": 0,
        "normal": 126
    },
    "commodity": {
        "high": 0,
        "normal": 147
    },
    "outbound-order": {
        "high": 0,
        "normal": 552
    },
    "return-plan-entry": {
        "high": 0,
        "normal": 172
    },
    "user-bill": {
        "high": 0,
        "normal": 198
    },
    "user-statement": {
        "high": 0,
        "normal": 590
    },
    "warehouse-entry": {
        "high": 0,
        "normal": 96
    }
}
```

## Host

### 1 默认首页

#### 1.1 首页

/admin

### 2 管理员

#### 2.1 管理员登录

`POST` /admin/login

| 参数     | 是否必填 | 备注   |
| -------- | -------- | ------ |
| username | 是       | 用户名 |
| password | 是       | 密码   |

#### 2.2 管理员登出

`DELETE` /admin/logout

#### 2.3 管理员角色列表

`GET` /admin/admin-roles

#### 2.4 新建管理员角色

`POST` /admin/admin-roles

| 参数        | 是否必填 | 备注                                         |
| ----------- | -------- | -------------------------------------------- |
| name        | 是       | 角色名                                       |
| permissions | 是       | 角色权限（可用权限参考`app/Permission.php`） |

#### 2.5 管理员角色详情

`GET` /admin/admin-roles/{admin_role}

#### 2.6 删除管理员角色

`DELETE` /admin/admin-roles/{admin_role}

#### 2.7 修改管理员角色

`PATCH` /admin/admin-roles/{admin_role}

| 参数        | 是否必填 | 备注                                         |
| ----------- | -------- | -------------------------------------------- |
| name        | 是       | 角色名                                       |
| permissions | 是       | 角色权限（可用权限参考`app/Permission.php`） |

#### 2.8 管理员列表 

`GET` /admin/admin-users

#### 2.9 新建管理员 

`POST` /admin/admin-users

| 参数              | 是否必填 | 备注     |
| ----------------- | -------- | -------- |
| username          | 是       | 用户名   |
| name              | 是       | 姓名     |
| password          | 是       | 密码     |
| default_warehouse | 否       | 默认仓库 |
| role_id           | 是       | 用户组   |

#### 2.10 管理员详情 

`GET` /admin/admin-users/{admin_user}

#### 2.11 删除管理员 

`DELETE` /admin/admin-users/{admin_user}

#### 2.12 修改管理员 

`PATCH` /admin/admin-users/{admin_user}

| 参数              | 是否必填 | 备注     |
| ----------------- | -------- | -------- |
| username          | 是       | 用户名   |
| name              | 是       | 姓名     |
| password          | 否       | 密码     |
| default_warehouse | 否       | 默认仓库 |
| role_id           | 是       | 用户组   |

#### 2.13 修改当前账户密码 

`PATCH` /admin/change-password

| 参数                  | 是否必填 | 备注       |
| --------------------- | -------- | ---------- |
| oldPassword           | 是       | 旧密码     |
| password              | 是       | 新密码     |
| password_confirmation | 是       | 确认新密码 |

#### 2.14 出口易OAuth鉴权 

`GET` /admin/chukouyi-oauth2

#### 2.15 FedEx鉴权 

`GET` /admin/fedex-oauth2/start

#### 2.16 FedEx获取Token 

`GET` /admin/fedex-oauth2/token

#### 2.17 USPS鉴权 

`GET` /admin/usps-oauth2/start

#### 2.18 USPS获取token 

`GET` /admin/usps-oauth2/token

### 3 小包产品

#### 3.1 小包产品列表 

`GET` /admin/commodities

| 参数                    | 是否必填 | 备注               |
| ----------------------- | -------- | ------------------ |
| barCode                 | 否       | 条码或SKU          |
| userId                  | 否       | 用户ID             |
| categoryId              | 否       | 分类ID             |
| name                    | 否       | 产品中文名或英文名 |
| warehouseId             | 否       | 仓库ID             |
| ids（暂不支持）         | 否       | 导出产品ID列表     |
| exportExcel（暂不支持） | 否       | 是否触发导出       |

#### 3.2 小包产品详情 

`GET` /admin/commodities/{commodity}

| 参数        | 是否必填 | 备注   |
| ----------- | -------- | ------ |
| {commodity} | 是       | 产品ID |

#### 3.3 删除小包产品 

`DELETE` /admin/commodities/{commodity}

| 参数        | 是否必填 | 备注   |
| ----------- | -------- | ------ |
| {commodity} | 是       | 产品ID |

#### 3.4 修改小包产品 

`PATCH` /admin/commodities/{commodity}

| 参数               | 是否必填 | 备注         |
| ------------------ | -------- | ------------ |
| {commodity}        | 是       | 产品ID       |
| category_id        | 是       | 产品分类     |
| declareEnglishName | 是       | 产品英文名   |
| declareChineseName | 是       | 产品中文名   |
| description        | 否       | 产品描述     |
| declareValue       | 是       | 声明价值     |
| weight             | 是       | 重量         |
| length             | 是       | 长           |
| width              | 是       | 宽           |
| height             | 是       | 高           |
| platformSKU        | 否       | 平台SKU      |
| hsCode             | 否       | 海关编码     |
| provenance         | 否       | 原产地       |
| hasBattery         | 否       | 是否带电池   |
| state              | 是       | 状态         |
| image              | 否       | 图片         |
| url                | 否       | 网络地址     |
| lower_than         | 否       | 最少库存提醒 |

#### 3.5 小包出入库记录 

`GET` /admin/inventory-logs

| 参数           | 是否必填 | 备注       |
| -------------- | -------- | ---------- |
| queryUserId    | 否       | 客户ID     |
| queryBarcode   | 否       | 产品条码   |
| querySKU       | 否       | 产品SKU    |
| queryType      | 否       | 出入库类型 |
| queryDateRange | 否       | 日期范围   |
| warehouseId    | 否       | 仓库ID     |

####  小包储位查询 

`GET` /admin/warehouse-commodities

| 参数                    | 是否必填 | 备注           |
| ----------------------- | -------- | -------------- |
| barCode                 | 否       | 产品条码       |
| userId                  | 否       | 用户ID         |
| declareEnglishName      | 否       | 产品英文名     |
| declareChineseName      | 否       | 产品中文名     |
| SKU                     | 否       | 产品SKU        |
| containerId             | 否       | 储位编号       |
| warehouseId             | 否       | 仓库ID         |
| ids（暂不支持）         | 否       | 导出产品ID列表 |
| exportExcel（暂不支持） | 否       | 是否触发导出   |

#### 3.7 小包库存转移 

`PATCH` /admin/warehouse-commodities/{id}/transfer

| 参数        | 是否必填 | 备注     |
| ----------- | -------- | -------- |
| containerId | 是       | 储位编号 |
| warehouseId | 是       | 仓库ID   |

### 4 小包头程

#### 4.1 小包头程列表 

`GET` /admin/warehouse-entries

#### 4.2 小包头程上架 

/admin/warehouse-entries/put-away

#### 4.3 搜索小包头程

`GET` /admin/warehouse-entries/search

#### 4.4 修改小包头程为已上架 

/admin/warehouse-entries/{id}/change-to-on-shelves-state

#### 4.5 打印小包头程

`GET` /admin/warehouse-entries/{id}/print

#### 4.6 小包头程详情 

`GET` /admin/warehouse-entries/{warehouse_entry}

#### 4.7 删除小包头程 

/admin/warehouse-entries/{warehouse_entry}

#### 4.8 查看小包头程货物详情 

`GET` /admin/warehouse-entry-box-items/{warehouse_entry_box_item}

### 5 一件代发

#### 5.1 拣货出库列表 

`GET` /admin/batch-outbound-orders

#### 5.2 新建拣货批次 

/admin/batch-outbound-orders

#### 5.3 打印拣货批次Label 

`GET` /admin/batch-outbound-orders/print-labels

#### 5.4 拣货批次详情 

`GET` /admin/batch-outbound-orders/{batch_outbound_order}

#### 5.5 删除拣货批次 

/admin/batch-outbound-orders/{batch_outbound_order}

#### 5.6 修改拣货批次 

/admin/batch-outbound-orders/{batch_outbound_order}

#### 5.7 取消拣货批次 

/admin/batch-outbound-orders/{id}/cancel

#### 5.8 完成拣货批次 

/admin/batch-outbound-orders/{id}/finish

#### 5.9 一件代发订单列表 

`GET` /admin/outbound-orders

#### 5.10 变更运输方式 

/admin/outbound-orders/change-shipping-channel

#### 5.11 扫描出库，搜索一件代发订单 

`GET` /admin/outbound-orders/search

#### 5.12 一件代发订单详情 

`GET` /admin/outbound-orders/{outbound_order}

#### 5.13 删除一件代发订单 

/admin/outbound-orders/{outbound_order}

#### 5.14 修改一件代发订单 

/admin/outbound-orders/{outbound_order}

#### 5.15 一件代发扫描出库

`GET` /admin/scan-order

#### 5.16 一件代发批量扣费 

/admin/scan-order/batch-charge

#### 5.17 一件代发确认并覆盖重量信息 

/admin/scan-order/confirm-weight/{id}

#### 5.18 未扣费订单列表 

`GET` /admin/scan-order/uncharged

#### 5.19 确认提交扫描结果 

/admin/scan-order/{id}

#### 5.20 修改一件代发订单包材 

/admin/scan-order/{id}/apply-packing-material

#### 5.21 执行一件代发订单扣费 

/admin/scan-order/{id}/charge

#### 5.22 撤销一件代发未扣费状态到已分拣 

/admin/scan-order/{id}/revert

#### 5.23 零星上下架 

/admin/scattered-put-away

### 6 虚拟仓

#### 6.1 虚拟仓订单详情

`虚拟仓其他功能与一件代发共用 `

`GET` /admin/direct-orders/{direct_order}

### 7 退件订单

#### 7.1 退件上架 

/admin/order-items/{id}/put-away

#### 7.2 退件订单产品详情 

`GET` /admin/order-items/{order_item}

#### 7.3 退件订单列表

`GET` /admin/return-orders

#### 7.4 退件订单认领 

/admin/return-orders/claim

#### 7.5 退件订单认领 

/admin/return-orders/get-claim

#### 7.6 退件订单上架 

/admin/return-orders/put-away

### 8 大宗产品

#### 8.1 大宗产品列表

`GET` /admin/bulk-commodities

#### 8.2 废弃大宗产品记录 

`GET` /admin/bulk-commodities/discard/records

#### 8.3 大宗产品储位记录 

`GET` /admin/bulk-commodities/storage/records

#### 8.4 大宗产品详情 

`GET` /admin/bulk-commodities/{bulk_commodity}

#### 8.5 删除大宗产品 

/admin/bulk-commodities/{bulk_commodity}

#### 8.6 修改大宗产品 

/admin/bulk-commodities/{bulk_commodity}

#### 8.7 大宗储位查询 

`GET` /admin/return-plan-entry-storage

### 9 大宗头程

#### 9.1 大宗头程单列表 

`GET` /admin/bulk-warehouse-entries

#### 9.2 大宗头程单详情 

`GET` /admin/bulk-warehouse-entries/{bulk_warehouse_entry}

#### 9.3 删除大宗头程单 

/admin/bulk-warehouse-entries/{bulk_warehouse_entry}

#### 9.4 修改大宗头程单 

/admin/bulk-warehouse-entries/{bulk_warehouse_entry}

#### 9.5 修改大宗头程单为已上架状态 

/admin/bulk-warehouse-entries/{id}/change-to-on-shelves-state

#### 9.6 清点大宗头程单货物 

/admin/bulk-warehouse-entries/{id}/items-check

#### 9.7 打印大宗头程单 

`GET` /admin/bulk-warehouse-entries/{id}/print

#### 9.8 大宗头程单上架 

/admin/bulk-warehouse-entries/{id}/put-away

#### 9.9 查看大宗头程单货物详情 

`GET` /admin/bulk-warehouse-entry-box-items/{bulk_warehouse_entry_box_item}

### 10 大宗订单

#### 10.1 大宗订单列表 

`GET` /admin/bulk-outbound-orders

#### 10.2 大宗订单详情 

`GET` /admin/bulk-outbound-orders/{bulk_outbound_order}

#### 10.3 删除大宗订单 

/admin/bulk-outbound-orders/{bulk_outbound_order}

#### 10.4 修改大宗订单 

/admin/bulk-outbound-orders/{bulk_outbound_order}

#### 10.5 大宗订单状态变更 

/admin/bulk-outbound-orders/{id}/change-state

#### 10.6 大宗订单执行扣费 

/admin/bulk-outbound-orders/{id}/charge

#### 10.7 大宗订单添加附加费名目 

/admin/bulk-outbound-orders/{id}/create-addtion-price

#### 10.8 大宗订单删除附加费名目 

/admin/bulk-outbound-orders/{id}/destroy-addtion-price

#### 10.9 大宗订单获取Tracking页 

/admin/bulk-outbound-orders/{id}/edit-tracking

#### 10.10 大宗订单获取单个Tracking 

/admin/bulk-outbound-orders/{id}/get-label

#### 10.11 大宗订单批量获取Tracking 

/admin/bulk-outbound-orders/{id}/get-labels

#### 10.12 大宗订单打印拣货单 

/admin/bulk-outbound-orders/{id}/print-pick-list

#### 10.13 大宗订单打印分箱单

/admin/bulk-outbound-orders/{id}/print-subbox-list

#### 10.14 大宗订单执行分箱 

/admin/bulk-outbound-orders/{id}/sub-box

#### 10.15 新建大宗订单分箱 

/admin/bulk-delivery-boxes

#### 10.16 删除大宗订单指定分箱 

/admin/bulk-delivery-boxes/{bulk_delivery_box}

#### 10.17 修改大宗订单指定分箱 

/admin/bulk-delivery-boxes/{bulk_delivery_box}

#### 10.18 删除大宗订单所有分箱 

/admin/bulk-delivery-boxes/{id}/delete-all

#### 10.19 批量上传大宗订单Tracking 

/admin/bulk-outbound-order-deliveries/{id}/batch-edit-tracking

#### 10.20 修改大宗订单指定箱子Tracking 

/admin/bulk-outbound-order-delivery-boxes/{id}/edit-tracking

### 11 退仓订单

#### 11.1 退仓入库扫描

/admin/return-plan-entries

#### 11.2 退仓计划包含的箱子详情 

/admin/return-plan-entries/box/{id}

#### 11.3 退仓计划列表，查看每个退仓计划包含的箱子详情 

/admin/return-plan-entries/list

#### 11.4 打印指定退仓计划的Label 

/admin/return-plan-entries/print-label/{id}/{type}

#### 11.5 搜索退仓计划 

`GET` /admin/return-plan-entries/search

| 参数   | 是否必填 | 备注                 |
| ------ | -------- | -------------------- |
| query1 | 是       | 原Tracking           |
| query2 | 是       | 规格剪裁后的Tracking |

#### 11.6 提交退仓计划扫描结果上架 

`PATCH` /admin/return-plan-entries/warehouse

| 参数            | 是否必填 | 备注                                       |
| --------------- | -------- | ------------------------------------------ |
| isTruck         | 否       | 是否卡车发货；默认false                    |
| isInboundFirst  | 否       | 是否优先入库；默认false                    |
| tracking        | 是       | Tracking                                   |
| barcodes        | 是       | 产品信息数组；产品信息对象见barcodes对象表 |
| unExistBarcodes | 否       | 异常产品条码数组；默认为空数组；           |

barcodes对象

| 参数        | 是否必填 | 备注                    |
| ----------- | -------- | ----------------------- |
| barcode     | 是       | 产品条码                |
| count       | 是       | 产品数量                |
| height      | 否       | 高度                    |
| length      | 否       | 长度                    |
| width       | 否       | 宽度                    |
| weight      | 否       | 重量                    |
| return_scan | 否       | 是否首次扫描；默认false |

#### 11.7 退仓计划详情 

/admin/return-plan-entries/{return_plan_entry}

#### 11.8 修改退仓计划 

/admin/return-plan-entries/{return_plan_entry}

#### 11.9 异常货物列表 

/admin/return-plan-entry-errors

#### 11.10 异常货物详情 

/admin/return-plan-entry-errors/{return_plan_entry_error}

#### 11.11 删除异常货物 

/admin/return-plan-entry-errors/{return_plan_entry_error}

#### 11.12 修改异常货物 

/admin/return-plan-entry-errors/{return_plan_entry_error}

#### 11.13 退仓入库删除列表，删除指定Tracking 

/admin/warehousestorage

#### 11.14 退仓入库删除指定Tracking 

/admin/warehousestorage/retun-plan-delete

###  12 物流

#### 12.1 每日检视 

/admin/daily-orders

#### 12.2 Manifests列表

/admin/manifests

#### 12.3 生成当前Manifests 

/admin/manifests

### 13 客户管理

#### 13.1 客户列表 

`GET` /admin/users

| 参数     | 是否必填 | 备注     |
| -------- | -------- | -------- |
| username | 否       | 客户名   |
| userId   | 否       | 客户ID   |
| phone    | 否       | 手机号   |
| state    | 否       | 客户状态 |

#### 13.2 修改客户状态 

`PATCH` /admin/users/{id}/change-state

| 参数          | 是否必填 | 备注         |
| ------------- | -------- | ------------ |
| {user}        | 是       | 客户ID       |
| state_comment | 否       | 状态更新附言 |
| state         | 是       | 客户状态     |

#### 13.3 查看客户折扣 

`查看客户折扣页，可获得客户与折扣信息，可以考虑和客户详情接口合并`

`GET` /admin/users/{id}/discounts

| 参数   | 是否必填 | 备注   |
| ------ | -------- | ------ |
| {user} | 是       | 客户ID |

#### 13.4 使用该客户登录

`GET` /admin/users/{user}/login

`接口未就绪`

#### 13.5 审核客户折扣 

`查看客户折扣页，可获得客户与折扣信息，可以考虑和客户详情接口合并`

`GET` /admin/users/{user}/review-discounts

| 参数   | 是否必填 | 备注   |
| ------ | -------- | ------ |
| {user} | 是       | 客户ID |

`PATCH` /admin/users/{user}/review-discounts

| 参数   | 是否必填 | 备注   |
| ------ | -------- | ------ |
| {user} | 是       | 客户ID |

#### 13.6 客户详情 

`GET` /admin/users/{user}

| 参数   | 是否必填 | 备注   |
| ------ | -------- | ------ |
| {user} | 是       | 客户ID |

#### 13.7 删除客户 

`DELETE` /admin/users/{user}

| 参数   | 是否必填 | 备注   |
| ------ | -------- | ------ |
| {user} | 是       | 客户ID |

#### 13.8 修改客户 

`PATCH` /admin/users/{user}

| 参数                 | 是否必填 | 备注                   |
| -------------------- | -------- | ---------------------- |
| {user}               | 是       | 客户ID                 |
| credit               | 是       | 客户信用               |
| state                | 否       | 客户状态               |
| can_use_bulk_service | 否       | 是否开通大宗业务       |
| can_use_direct_order | 否       | 是否开通开通虚拟仓业务 |
| can_use_return_plan  | 否       | 是否开通退仓计划       |
| can_use_check_repair | 否       | 是否开通维修检测       |
| can_claim            | 否       | 是否开通退件认领       |
| shipping_insurance   | 否       | 是否开通运费险         |
| support_tickets      | 否       | 是否开通工单           |

### 14 站内消息

#### 14.1 站内消息列表

/admin/messages

#### 14.2 站内消息已读 

/admin/messages/{message}

### 15 工单

#### 15.1 工单列表 

/admin/support-tickets

#### 15.2 查看工单 

/home/support-tickets/show

#### 15.3 修改工单状态 

/admin/support-tickets/change-status

#### 15.4 关闭工单 

/admin/support-tickets/close

#### 15.5 通过工单进行赔付 

/admin/support-tickets/compensate/{id}

#### 15.6 回复工单 

/admin/support-tickets/reply

### 16 账单流水

#### 16.1 金额流水列表 

/admin/user-statements

#### 16.2 欠费账单列表 

/admin/user-statements/bills/list

#### 16.3 修改欠费账单备注信息 

/admin/user-statements/bills/{id}

#### 16.4 订单补扣/客户充值 

/admin/user-statements

### 17 数据统计

#### 17.1 操作记录 

/admin/revisionable

#### 17.2 大宗订单统计 

/admin/statistics/bulk-outbound-orders

#### 17.3 一件代发订单统计 

/admin/statistics/outbound-orders

#### 17.4 销售提成提现统计 

/admin/statistics/profit-cashed-out

#### 17.5 销售提成详情统计 

/admin/statistics/profit-details

#### 17.6 销售提成统计 

/admin/statistics/profit-statements

#### 17.7 退仓计划统计 

/admin/statistics/return-plan-entries

#### 17.8 销售业绩统计 

/admin/statistics/sales-performances

#### 17.9 欠费账单统计 

/admin/statistics/user-bills

### 18 系统设置

#### 18.1 获取系统设置 

/admin/setting/{key}

#### 18.2 更新系统设置 

/admin/setting/{key}

#### 18.3 渠道列表 

/admin/shipping-channels

#### 18.4 新建渠道 

/admin/shipping-channels

#### 18.5 渠道详情 

/admin/shipping-channels/{shipping_channel}

#### 18.6 删除渠道 

/admin/shipping-channels/{shipping_channel}

#### 18.7 修改渠道 

/admin/shipping-channels/{shipping_channel}

#### 18.8 包材列表 

/admin/bulk-packing-materials

#### 18.9 新建包材 

/admin/bulk-packing-materials

#### 18.10 包材详情 

/admin/bulk-packing-materials/{bulk_packing_material}

#### 18.11 删除包材 

/admin/bulk-packing-materials/{bulk_packing_material}

#### 18.12 修改包材 

/admin/bulk-packing-materials/{bulk_packing_material}

#### 18.13 包材列表 

/admin/packing-materials

#### 18.14 新建包材 

/admin/packing-materials

#### 18.15 包材详情 

/admin/packing-materials/{packing_material}

#### 18.16 删除包材 

/admin/packing-materials/{packing_material}

#### 18.17 修改包材 

/admin/packing-materials/{packing_material}

#### 18.18 仓库地址列表 

/admin/warehouse-address

#### 18.19 新建仓库 

/admin/warehouse-address

#### 18.20 切换仓库 

/admin/warehouse-address/set-default/{id}

#### 18.21 仓库详情 

/admin/warehouse-address/{warehouse_address}

#### 18.22 删除仓库 

/admin/warehouse-address/{warehouse_address}

#### 18.23 修改仓库 

/admin/warehouse-address/{warehouse_address}

## Client

### 1 默认首页

#### 1.1 首页

/home

#### 1.2 大宗首页

/bulk-service

#### 1.3 退仓首页

/return-plan

### 2 帐号

#### 2.1 帐号登录

`POST` /login

| 参数     | 是否必填 | 备注   |
| -------- | -------- | ------ |
| username | 是       | 用户名 |
| password | 是       | 密码   |

#### 2.2 帐号登出

`POST` /logout

#### 2.3 帐号注册

/register

#### 2.4 重置密码

/password/reset

#### 2.5 资质认证

/home/certificate

#### 2.6 修改密码

/home/change-password

#### 2.7 验证邮箱

/verify-email/{token}

### 3 小包产品

#### 3.1 小包产品列表

`GET` /home/commodities

| 参数                    | 是否必填 | 备注               |
| ----------------------- | -------- | ------------------ |
| barCode                 | 否       | 条码或SKU          |
| warehouseId             | 否       | 仓库ID             |
| categoryId              | 否       | 分类ID             |
| name                    | 否       | 产品中文名或英文名 |
| ids（暂不支持）         | 否       | 导出产品ID列表     |
| exportExcel（暂不支持） | 否       | 是否触发导出       |

#### 3.2 新建小包产品

`POST` /home/commodities

| 参数               | 是否必填 | 备注         |
| ------------------ | -------- | ------------ |
| SKU                | 是       | 产品SKU      |
| barCode            | 否       | 产品条码     |
| category_id        | 是       | 产品分类     |
| declareEnglishName | 是       | 产品英文名   |
| declareChineseName | 是       | 产品中文名   |
| description        | 否       | 产品描述     |
| declareValue       | 是       | 声明价值     |
| weight             | 是       | 重量         |
| length             | 是       | 长           |
| width              | 是       | 宽           |
| height             | 是       | 高           |
| platformSKU        | 否       | 平台SKU      |
| hsCode             | 否       | 海关编码     |
| provenance         | 否       | 原产地       |
| hasBattery         | 否       | 是否带电池   |
| state              | 是       | 状态         |
| image              | 否       | 图片         |
| url                | 否       | 网络地址     |
| lower_than         | 否       | 最少库存提醒 |

#### 3.3 修改小包产品

`PATCH` /home/commodities/{commodity}

| 参数               | 是否必填 | 备注         |
| ------------------ | -------- | ------------ |
| {commodity}        | 是       | 产品ID       |
| category_id        | 是       | 产品分类     |
| declareEnglishName | 是       | 产品英文名   |
| declareChineseName | 是       | 产品中文名   |
| description        | 否       | 产品描述     |
| declareValue       | 是       | 声明价值     |
| weight             | 是       | 重量         |
| length             | 是       | 长           |
| width              | 是       | 宽           |
| height             | 是       | 高           |
| platformSKU        | 否       | 平台SKU      |
| hsCode             | 否       | 海关编码     |
| provenance         | 否       | 原产地       |
| hasBattery         | 否       | 是否带电池   |
| state              | 是       | 状态         |
| image              | 否       | 图片         |
| url                | 否       | 网络地址     |
| lower_than         | 否       | 最少库存提醒 |

#### 3.4 小包产品详情

/home/commodities/{commodity}

| 参数        | 是否必填 | 备注   |
| ----------- | -------- | ------ |
| {commodity} | 是       | 产品ID |

#### 3.5 启用小包产品

/home/commodities/{commodity}/enable

| 参数        | 是否必填 | 备注   |
| ----------- | -------- | ------ |
| {commodity} | 是       | 产品ID |

#### 3.6 禁用小包产品

/home/commodities/{commodity} 

| 参数        | 是否必填 | 备注   |
| ----------- | -------- | ------ |
| {commodity} | 是       | 产品ID |

#### 3.7 打印小包产品条码

`GET` /home/commodities/print

| 参数  | 是否必填 | 备注           |
| ----- | -------- | -------------- |
| ids   | 是       | 打印产品ID列表 |
| nums  | 否       | 默认1,产品数量 |
| style | 否       | 默认Product85  |

#### 3.8 确认接受小包产品协议

`PATCH` /home/commodities/confirm-caluse

#### 3.9 批量上传小包产品

`POST` /home/commodities/batch-create

| 参数 | 是否必填 | 备注              |
| ---- | -------- | ----------------- |
| file | 是       | 待上传的excel文件 |

#### 3.10 小包产品转大宗产品

`PATCH` /home/commodities/{commodity}/change-type

| 参数        | 是否必填 | 备注                 |
| ----------- | -------- | -------------------- |
| newBarCode  | 是       | 转大宗产品条码       |
| count       | 是       | 转换产品数量         |
| warehouseId | 否       | 增加该产品库存的仓库 |

#### 3.11 小包库存

/home/warehouse-commodities

#### 3.12 小包出入库日志

/home/inventory-logs

### 4 小包头程

#### 4.1 小包头程列表

/home/warehouse-entries

#### 4.2 新建小包头程

/home/warehouse-entries

#### 4.3 修改小包头程

/home/warehouse-entries/{warehouse_entry}

#### 4.4 小包头程详情

/home/warehouse-entries/{warehouse_entry}

#### 4.5 删除小包头程

/home/warehouse-entries/{warehouse_entry}

#### 4.6 打印小包头程

/home/warehouse-entries/{id}/print

#### 4.7 批量上传小包头程

/home/warehouse-entries/batch-create

### 5 一件代发

#### 5.1 一件代发列表

/home/outbound-orders

#### 5.2 新建一件代发

/home/outbound-orders

#### 5.3 修改一件代发

/home/outbound-orders/{outbound_order} 

#### 5.4 一件代发详情

/home/outbound-orders/{outbound_order}

#### 5.5 删除一件代发

/home/outbound-orders/{outbound_order}

#### 5.6 确认订单

/home/outbound-orders/{id}/confirm

#### 5.7 取消确认订单

/home/outbound-orders/{id}/cancel-confirm 

#### 5.8 批量上传订单

/home/outbound-orders/batch-create

#### 5.9 批量确认订单

/home/outbound-orders/batch-confirm

#### 5.10 批量取消确认订单

/home/outbound-orders/batch-revert

#### 5.11 批量删除订单

/home/outbound-orders/batch-delete

### 6 虚拟仓

#### 6.1 虚拟仓订单列表

`GET` /home/direct-orders 

| 参数    | 是否必填 | 备注                  |
| ------- | -------- | --------------------- |
| perPage | 否       | 待上传的产品excel文件 |

#### 6.2 虚拟仓订单详情

`GET` /home/direct-orders/{direct_order}

| 参数           | 是否必填 | 备注         |
| -------------- | -------- | ------------ |
| {direct_order} | 是       | 虚拟仓订单ID |

#### 6.3 虚拟仓头程列表

/home/direct-warehouse-entries

#### 6.4 新建虚拟仓头程

/home/direct-warehouse-entries

#### 6.5 修改虚拟仓头程

/home/direct-warehouse-entries/{direct_warehouse_entry}

#### 6.6 虚拟仓头程详情

/home/direct-warehouse-entries/{direct_warehouse_entry}

#### 6.7 删除虚拟仓头程

/home/direct-warehouse-entries/{direct_warehouse_entry}

### 7 退件订单

#### 7.1 退件订单列表

/home/return-orders

#### 7.2 新建退件订单

/home/return-orders

#### 7.3 修改退件订单

/home/return-orders/{return_order}

#### 7.4 退件订单详情

/home/return-orders/{return_order} 

#### 7.5 删除退件订单

/home/return-orders/{return_order} 

#### 7.6 确认退件订单

/home/return-orders/{id}/confirm

#### 7.7 批量上传退件订单

/home/return-orders/batch-create

### 8 大宗产品

#### 8.1 大宗产品列表

/bulk-service/commodities

#### 8.2 新建大宗产品

/bulk-service/commodities

#### 8.3 修改大宗产品

/bulk-service/commodities/{commodity}

#### 8.4 大宗产品详情

/bulk-service/commodities/{commodity}

#### 8.5 启用大宗产品

/bulk-service/commodities/{id}/enable

#### 8.6 禁用大宗产品

/bulk-service/commodities/{commodity}

#### 8.7 弃置大宗产品

/bulk-service/commodities/{id}/discard

#### 8.8 大宗产品转小包产品

/bulk-service/commodities/{id}/change-type

#### 8.9 打印大宗产品条码

/bulk-service/commodities/print

#### 8.10 确认接受大宗产品协议

/bulk-service/commodities/confirm-caluse

#### 8.11 批量上传大宗产品

/bulk-service/commodities/batch-create

#### 8.12 大宗产品库存查询

/bulk-service/commodities/storage/records

### 9 大宗头程

#### 9.1 大宗头程列表

/bulk-service/warehouse-entries

#### 9.2 新建大宗头程

/bulk-service/warehouse-entries

#### 9.3 修改大宗头程

/bulk-service/warehouse-entries/{warehouse_entry}

#### 9.4 大宗头程详情

/bulk-service/warehouse-entries/{warehouse_entry}

#### 9.5 删除大宗头程

/bulk-service/warehouse-entries/{warehouse_entry}

#### 9.6 批量上传大宗头程

/bulk-service/warehouse-entries/batch-create

#### 9.7 打印大宗头程

/bulk-service/warehouse-entries/{id}/print

#### 9.8 申请大宗头程清点

/bulk-service/warehouse-entries/{id}/request-count

#### 9.9 查看大宗头程清点结果

/bulk-service/warehouse-entries/{id}/count-tail

### 10 大宗订单

#### 10.1 大宗订单列表

`GET` /bulk-service/outbound-orders

#### 10.2 新建大宗订单

`POST` /bulk-service/outbound-orders

| 参数       | 是否必填 | 备注                                                         |
| ---------- | -------- | ------------------------------------------------------------ |
| type       | 是       | 大宗订单类型；支持ve、vc、fba、wayfair、other                |
| deliveries | 是       | 发货信息数组；vc、fba、other类型必填；发货信息对象见Delivery对象表 |
| boxes      | 是       | 分箱数组；ve、wayfair类型必填；箱子对象见Box对象表           |

Delivery对象

| 参数        | 是否必填 | 备注                                                |
| ----------- | -------- | --------------------------------------------------- |
| commodities | 是       | 产品信息数组；产品信息对象见DeliveryCommodity对象表 |
| formData    | 是       | 订单信息、收发地址信息；                            |

DeliveryCommodity对象

| 参数       | 是否必填 | 备注                     |
| ---------- | -------- | ------------------------ |
| id         | 是       | 产品ID                   |
| count      | 是       | 订单信息、收发地址信息； |
| newBarcode | 否       | 新条码                   |

formData对象

| 参数                | 是否必填 | 备注                    |
| ------------------- | -------- | ----------------------- |
| consigneeAddress    | 是       | 地址对象                |
| reference_1         | 否       | references 1#           |
| sub_box_type        | 否       | 是否混合SKU分箱；默认否 |
| third_part_order_id | 否       | 第三方订单号            |
| warehouse_code      | 否       | 仓库编码                |

consigneeAddress对象

| 参数         | 是否必填 | 备注                    |
| ------------ | -------- | ----------------------- |
| city         | 否       | 收货城市                |
| company_name | 否       | references 1#           |
| postal_code  | 否       | 是否混合SKU分箱；默认否 |
| state        | 否       | 第三方订单号            |
| street1      | 否       | 仓库编码                |
| street2      | 否       | 收货地址2               |

Box对象

| 参数            | 是否必填 | 备注                                     |
| --------------- | -------- | ---------------------------------------- |
| commoditiesKeys | 否       | 产品ID数组                               |
| items           | 是       | 箱子包含的产品对象；详情见BoxCommodity表 |
| label_image_url | 是       | 上传Label文件返回的文件URL               |
| tracking_no     | 是       | 箱子对应的Tracking                       |

BoxCommodity

| 参数  | 是否必填 | 备注     |
| ----- | -------- | -------- |
| id    | 是       | 产品ID   |
| count | 是       | 产品数量 |

#### 10.3 修改大宗订单

`PATCH` /bulk-service/outbound-orders/{outbound_order}

| 参数             | 是否必填 | 备注                                               |
| ---------------- | -------- | -------------------------------------------------- |
| {outbound_order} | 是       | 大宗订单ID                                         |
| deliveries       | 是       | 发货信息数组；vc、fba、other类型必填；同10.2参数； |
| boxes            | 是       | 分箱数组；ve、wayfair类型必填；同10.2参数；        |

#### 10.4 大宗订单详情

`GET` /bulk-service/outbound-orders/{outbound_order}

| 参数             | 是否必填 | 备注       |
| ---------------- | -------- | ---------- |
| {outbound_order} | 是       | 大宗订单ID |

#### 10.5 删除大宗订单

`DELETE` /bulk-service/outbound-orders/{outbound_order}

| 参数             | 是否必填 | 备注       |
| ---------------- | -------- | ---------- |
| {outbound_order} | 是       | 大宗订单ID |

#### 10.6 批量上传大宗订单

`POST` /bulk-service/outbound-orders/batch-create

| 参数 | 是否必填 | 备注              |
| ---- | -------- | ----------------- |
| file | 是       | 待上传的excel文件 |

#### 10.7 修改大宗订单状态

`PATCH` /bulk-service/outbound-orders/{outbound_order}/change-state

| 参数             | 是否必填 | 备注             |
| ---------------- | -------- | ---------------- |
| {outbound_order} | 是       | 大宗订单ID       |
| event            | 是       | 订单状态修改事件 |

#### 10.8 导出大宗订单分箱

`GET` /bulk-service/outbound-orders/{outbound_order}/export-sub-boxes

| 参数             | 是否必填 | 备注       |
| ---------------- | -------- | ---------- |
| {outbound_order} | 是       | 大宗订单ID |

#### 10.9 获取大宗订单箱唛

`GET` /bulk-service/outbound-orders/{outbound_order}/get-packing-slip

| 参数             | 是否必填 | 备注       |
| ---------------- | -------- | ---------- |
| {outbound_order} | 是       | 大宗订单ID |

#### 10.10 上传大宗订单箱唛

`PATCH` /bulk-service/outbound-order-deliveries/{outbound_order}/updateSlip

| 参数                 | 是否必填 | 备注                             |
| -------------------- | -------- | -------------------------------- |
| {outbound_order}     | 是       | 大宗订单发货信息ID               |
| is_partnered         | 否       | 是否为第三方付款（功能已停用）； |
| shipment_type        | 否       | 货件类型（功能已停用）；         |
| shipping_channel_key | 是       | 发货渠道                         |
| packing_slip         | 是       | 箱唛；                           |
| bill_of_landing      | 否       | 提货单；卡车渠道必填；           |

#### 10.11 大宗订单补充备注

`PATCH` /bulk-service/outbound-orders/{outbound_order}/remark-save

| 参数             | 是否必填 | 备注       |
| ---------------- | -------- | ---------- |
| {outbound_order} | 是       | 大宗订单ID |
| remark           | 是       | 备注       |

#### 10.12 大宗订单补充地址

`POST` /bulk-service/outbound-order-delivery/{outbound_order}/address-save

| 参数             | 是否必填 | 备注       |
| ---------------- | -------- | ---------- |
| {outbound_order} | 是       | 大宗订单ID |
| remark           | 是       | 备注       |

#### 10.13 自提渠道大宗订单，批量补充Tracking

/bulk-service/outbound-order-deliveries/{outbound_order}/batch-upload-tracking

### 11 退仓订单

#### 11.1 退仓异常产品列表

/return-plan/errors

#### 11.2 退仓异常产品详情

/return-plan/errors/{error}

#### 11.3 退仓异常产品处理

`弃置、换标、拍照`

/return-plan/errors/{error}

#### 11.4 退仓计划列表

/return-plan/return-plan-entries

#### 11.5 新建退仓计划

`POST` /return-plan/return-plan-entries

#### 11.6 修改退仓计划

/return-plan/return-plan-entries/{return_plan_entry}

#### 11.7 退仓计划详情

/return-plan/return-plan-entries/{return_plan_entry}

#### 11.8 删除退仓计划

/return-plan/return-plan-entries/{return_plan_entry}

#### 11.9 确认退仓计划

/return-plan/return-plan-entries/{id}/confirm

#### 11.10 打印退仓计划

/return-plan/return-plan-entries/{id}/print 

#### 11.11 批量上传退仓计划

/return-plan/return-plan-entries/batch-create

#### 11.12 批量确认退仓计划

/return-plan/return-plan-entries/batch-confirm

### 12 站内消息

#### 12.1 站内消息列表

/home/messages

#### 12.2 全部已读站内消息

/home/messages/read-all

### 13 工单

#### 13.1 工单列表

/home/support-tickets

#### 13.2 工单详情

/home/support-tickets/show

#### 13.3 新建工单

/home/support-tickets

#### 13.4 关闭工单

/home/support-tickets/close

#### 13.5 重新打开工单

/home/support-tickets/reopen

#### 13.6 回复工单

/home/support-tickets/reply

### 14 账单流水

#### 14.1 充值

/hone/online-charge

#### 14.2 金额流水列表

/home/user-statements

#### 14.3 账单列表

/home/user-statements/bills/list

### 15 系统设置

#### 15.1 图片转PDF

/images-to-pdf

#### 15.2 运费计算器

/shipping-charge-calculator

#### 15.3 修改语言

/set-lang/{lang}

#### 15.4 设置最小余额

/home/settings

#### 15.5 仓库列表

/home/warehouse-address

#### 15.6 切换仓库

/home/warehouse-address/set-default/{id}

#### 15.7 马帮帐号列表

/home/mabang/mabang-account

#### 15.8 MWS帐号列表

/home/mws-accounts
