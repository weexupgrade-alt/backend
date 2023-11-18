# 拣货/打包作业梳理

根据订单、料箱构造拣货作业数据，在单元测试里面，每个方法测试以后，模拟对应的回调测试

## 拣货/打包作业控制器

以批次为主线：

App\Http\Controller\Admin\RobotOrderJobController

- 新作业/NEW
- 新的暂停作业/NEWHOLD
- 取消作业(任务)/CANCEL
- 暂停作业(任务)/HOLD
- 更新作业/UPDATE
- 释放暂停作业/HOLDRELEASE
- 按批次 id 查询作业状态（前端轮询）
- 批次下的某个作业务查询（待定）
- 作业/任务重试（待定）

更新批次对应的状态，入口校验

## 拣货/打包作业回调

App\Http\Controller\Api\Robot\RobotController@orderJobResult

回调原始日志存储

根据不同的回调事件进行处理，因为是异步通知，简单操作可以同步完成以后返回结果，复杂操作可以考虑分发先分发 job 返回结果，job 在后台执行

- REJECT/新任务被拒绝
- ACCEPT/新任务已接受
- UPDATEREJECT/更新被拒绝
- UPDATECOMPLETE/更新完成
- CANCELREJECT/取消被拒绝
- CANCELCOMPLETE/取消完成
- HOLDREJECT/暂停被拒绝
- HOLDCOMPLETE/暂停完成
- HOLDRELEASEREJECT/释放暂停被拒绝
- HOLDRELEASECOMPLETE/释放暂停完成
- TOTEINDUCT/托盘归档
- TOTEMOVE/托盘移动
- PICK/单个拣货完成
- PICKCOMPLETE/所有拣货完成

## 产品拣货出库接口定义

### 1. 提交机器人分拣

#### url:

/admin/batch-outbound-orders/{id}/sort-with-robot

#### name

admin.batch-outbound-orders.sort-with-robot

#### method

POST

#### 参数校验：

| 字段   | 说明                       | 类型    | 校验                                       | 是否必填 |
| ------ | -------------------------- | ------- | ------------------------------------------ | -------- |
| id     | 批次id                     | integer | 分拣中 && 流通区拣货 && 非机器人分拣的批次 | √       |
| isHold | 是否创建暂停状态的分拣作业 | bool    | 默认 false                                 |          |

#### 返回数据：

成功：

```json
{
    "data": [],
    "meta": [],
    "message": "操作成功",
    "code": 200
}
```

失败：

### 2. 暂停机器人分拣

#### url

/admin/batch-outbound-orders/{id}/hold-robot-sort

#### name:

admin.batch-outbound-orders.hold-robot-sort

#### method

PATCH

#### 参数

| 字段        | 说明          | 类型    | 校验                   | 是否必填 |
| ----------- | ------------- | ------- | ---------------------- | -------- |
| id          | 批次id        | integer | 分拣中 &&  机器人分拣 | √       |
| robotJobIds | 机器人作业ids | array   | 作业进行中             |          |

#### 返回数据：

成功：

```json
{
    "data": [],
    "meta": [],
    "message": "操作成功",
    "code": 200
}
```

失败：

### 3. 释放已暂停的机器人分拣

#### url

/admin/batch-outbound-orders/{id}/held-robot-sort-release

#### name:

admin.batch-outbound-orders.held-robot-sort-release

#### method

PATCH

#### 参数

| 字段        | 说明          |  类型  | 校验                   | 是否必填 |
| :---------- | ------------- | :-----: | ---------------------- | -------- |
| id          | 批次id        | integer | 分拣中 &&  机器人分拣 | √       |
| robotJobIds | 机器人作业ids |  array  | 作业已暂停             |          |

#### 返回数据：

成功：

```json
{
    "data": [],
    "meta": [],
    "message": "操作成功",
    "code": 200
}
```

失败：

### 4. 取消机器人分拣（终止拣货）

#### url

/admin/batch-outbound-orders/{id}/cancel-robot-sort

#### name:

admin.batch-outbound-orders.cancel-robot-sort

#### method

PATCH

#### 参数

| 字段        | 说明          | 类型    | 校验                           | 是否必填 |
| ----------- | ------------- | ------- | ------------------------------ | -------- |
| id          | 批次id        | integer | 分拣中 &&  机器人分拣         | √       |
| robotJobIds | 机器人作业ids | array   | 作业进行中 or 已暂停 or 已接受 |          |

#### 返回数据：

成功：

```json
{
    "data": [],
    "meta": [],
    "message": "操作成功",
    "code": 200
}
```

失败：

### 5. 更新机器人分拣「优先级、组优先级的调整」

#### url

/admin/batch-outbound-orders/{id}/update-robot-sort

#### name:

admin.batch-outbound-orders.update-robot-sort

#### method

PATCH

#### 参数

| 字段      | 说明           | 类型    | 校验                   | 是否必填 |
| --------- | -------------- | ------- | ---------------------- | -------- |
| id        | 批次id         | integer | 分拣中 &&  机器人分拣 | √       |
| robotJobs | 机器人作业列表 | array   |                        | √       |

#### 返回数据：

成功：

```json
{
    "data": [],
    "meta": [],
    "message": "操作成功",
    "code": 200
}
```

失败：

### 6. 查询-机器人分拣-状态

#### url

/admin/batch-outbound-orders/{id}/get-robot-sort-status

#### name

admin.batch-outbound-orders.get-robot-sort-status

#### method

GET

#### 参数

| 字段 | 说明   | 类型    | 校验                   |
| ---- | ------ | ------- | ---------------------- |
| id   | 批次id | integer | 分拣中 &&  机器人分拣 |

#### 返回数据：

成功：

```json
{
    "data": {
        "current_page": 1,
        "data": [
            {
                "id": 563274139306168320,
                "warehouse_id": 1,
                "admin_id": 1,
                "robot_id": null,
                "batch_id": 563274126828113920,
                "tote_id": null,
                "state": "PROCESSING",
                "job_method": "SINGLE",
                "job_date": "2023-11-09",
                "job_priority": 0,
                "job_priority_group": null,
                "next_work_area": null,
                "single_unit": true,
                "tote_sn": null,
                "created_at": "2023-11-09T08:18:27.000000Z",
                "updated_at": "2023-11-09T08:18:28.000000Z",
                "tasks": [
                    {
                        "id": 563274139339722752,
                        "job_id": 563274139306168320,
                        "warehouse_id": 1,
                        "container_id": 68942175,
                        "storage_area": "rack",
                        "user_id": 1,
                        "commodity_id": 563274128346451968,
                        "orderable_id": 563274128300314624,
                        "orderable_type": "App\\OutboundOrder",
                        "order_sn": "O810002311090001",
                        "order_line_id": "1",
                        "order_task_id": "563274139339722752",
                        "state": "PROCESSING",
                        "cust_owner": "81000",
                        "site_id": "IL1",
                        "task_status": null,
                        "task_type": "PICK",
                        "task_sequence": 0,
                        "task_sub_sequence": 0,
                        "task_travel_priority": 0,
                        "task_location": "rack-68942175",
                        "task_zone": null,
                        "task_work_area": null,
                        "task_qty": 1,
                        "exec_qty": null,
                        "exec_user": null,
                        "exec_date": null,
                        "exec_robot": null,
                        "execption_code": null,
                        "execption_reason": null,
                        "item_no": "47922549",
                        "item_upc": "sed",
                        "item_desc": "possimus",
                        "item_style": null,
                        "item_color": null,
                        "item_size": null,
                        "item_length": "38.00",
                        "item_width": "30.00",
                        "item_height": "14.00",
                        "item_weight": "4371.00",
                        "item_image_url": null,
                        "lot_no": null,
                        "capture_lot_no": null,
                        "serial_no": null,
                        "capture_serial_no": null,
                        "capture_serial_no_qty": null,
                        "exec_barcode": null,
                        "custom_1": null,
                        "custom_2": null,
                        "custom_3": null,
                        "custom_4": null,
                        "custom_5": null,
                        "custom_6": null,
                        "custom_7": null,
                        "custom_8": null,
                        "custom_9": null,
                        "custom_10": null,
                        "created_at": "2023-11-09T08:18:27.000000Z",
                        "updated_at": "2023-11-09T08:18:28.000000Z"
                    }
                ]
            },
            {
                "id": 563274139192922112,
                "warehouse_id": 1,
                "admin_id": 1,
                "robot_id": null,
                "batch_id": 563274126828113920,
                "tote_id": null,
                "state": "PROCESSING",
                "job_method": "SINGLE",
                "job_date": "2023-11-09",
                "job_priority": 0,
                "job_priority_group": null,
                "next_work_area": null,
                "single_unit": true,
                "tote_sn": null,
                "created_at": "2023-11-09T08:18:27.000000Z",
                "updated_at": "2023-11-09T08:18:28.000000Z",
                "tasks": [
                    {
                        "id": 563274139226476544,
                        "job_id": 563274139192922112,
                        "warehouse_id": 1,
                        "container_id": 8429,
                        "storage_area": "rack",
                        "user_id": 1,
                        "commodity_id": 563274130972086272,
                        "orderable_id": 563274130942726144,
                        "orderable_type": "App\\OutboundOrder",
                        "order_sn": "O810022311090001",
                        "order_line_id": "1",
                        "order_task_id": "563274139226476544",
                        "state": "PROCESSING",
                        "cust_owner": "81002",
                        "site_id": "IL1",
                        "task_status": null,
                        "task_type": "PICK",
                        "task_sequence": 0,
                        "task_sub_sequence": 0,
                        "task_travel_priority": 0,
                        "task_location": "rack-8429",
                        "task_zone": null,
                        "task_work_area": null,
                        "task_qty": 1,
                        "exec_qty": null,
                        "exec_user": null,
                        "exec_date": null,
                        "exec_robot": null,
                        "execption_code": null,
                        "execption_reason": null,
                        "item_no": "27438168",
                        "item_upc": "mollitia",
                        "item_desc": "eos",
                        "item_style": null,
                        "item_color": null,
                        "item_size": null,
                        "item_length": "49.00",
                        "item_width": "38.00",
                        "item_height": "5.00",
                        "item_weight": "23535.00",
                        "item_image_url": null,
                        "lot_no": null,
                        "capture_lot_no": null,
                        "serial_no": null,
                        "capture_serial_no": null,
                        "capture_serial_no_qty": null,
                        "exec_barcode": null,
                        "custom_1": null,
                        "custom_2": null,
                        "custom_3": null,
                        "custom_4": null,
                        "custom_5": null,
                        "custom_6": null,
                        "custom_7": null,
                        "custom_8": null,
                        "custom_9": null,
                        "custom_10": null,
                        "created_at": "2023-11-09T08:18:27.000000Z",
                        "updated_at": "2023-11-09T08:18:28.000000Z"
                    }
                ]
            }
        ],
        "first_page_url": "http:\/\/localhost\/admin\/batch-outbound-orders\/563274126828113920\/get-robot-sort-status?page=1",
        "from": 1,
        "last_page": 1,
        "last_page_url": "http:\/\/localhost\/admin\/batch-outbound-orders\/563274126828113920\/get-robot-sort-status?page=1",
        "links": [
            {
                "url": null,
                "label": "« Previous",
                "active": false
            },
            {
                "url": "http:\/\/localhost\/admin\/batch-outbound-orders\/563274126828113920\/get-robot-sort-status?page=1",
                "label": "1",
                "active": true
            },
            {
                "url": null,
                "label": "Next »",
                "active": false
            }
        ],
        "next_page_url": null,
        "path": "http:\/\/localhost\/admin\/batch-outbound-orders\/563274126828113920\/get-robot-sort-status",
        "per_page": 20,
        "prev_page_url": null,
        "to": 10,
        "total": 10
    },
    "meta": [],
    "message": "操作成功",
    "code": 200
}
```

失败：

### 7. 批量提交机器人分拣

#### url:

/admin/batch-outbound-orders/batch-sort-with-robot

#### name

admin.batch-outbound-orders.batch-sort-with-robot

#### method

POST

#### 参数校验：

| 字段   | 说明                       | 类型  | 校验                                       | 是否必填 |
| ------ | -------------------------- | ----- | ------------------------------------------ | -------- |
| ids    | 批次id                     | array | 分拣中 && 流通区拣货 && 非机器人分拣的批次 | √       |
| isHold | 是否创建暂停状态的分拣作业 | bool  | 默认 false                                 |          |

#### 返回数据：

成功：

```json
{
    "data": [],
    "meta": [],
    "message": "操作成功",
    "code": 200
}
```

失败：

## 产品拣货出库，数据字段梳理

### batch_outbound_orders

| 字段名    | 字段类型 | 字段长度 | 有效值         | 描述                     | 缺省值 |
| --------- | -------- | -------- | -------------- | ------------------------ | ------ |
| sort_with | enum     |          | robot/manual   | 拣货方式：机器人/人工    | manual |
| sort_area | enum     |          | rack/stack/mix | 拣货区域：流通/密集/混合 | rack   |

## 异步任务清单

- [x] 创建机器人拣货
- [x] 推送机器人拣货作业
- [x] 暂停机器人拣货作业
- [x] 释放暂停机器人拣货作业
- [x] 取消机器人拣货作业
- [x] 更新机器人拣货作业
- [x] 机器人回调


## 订单取消、弃置时，取消对应的机器人作业

1. Host 端 「撤销分拣」

2. Client 弃置订单

    弃置时如果是 static::STATE_SORTING 状态，取消对应的机器人拣货作业

3. Host 弃置订单

    弃置时如果是 STATE_SORTING/分拣中状态，取消对应的机器人拣货作业

综上：

1. 撤销分拣方法中，取消对应的机器人作业

2. 订单删除ing，如果是 STATE_SORTING/分拣中状态，取消对应的机器人拣货作业
