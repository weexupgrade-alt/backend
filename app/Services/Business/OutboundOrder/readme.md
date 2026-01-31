### 出库单 Service 化

#### 创建分拣批次
- 传参：`ids`、`sortWith`、`admin_id`（混合拣货时）
- 返回值：`OutboundOrderPickingBatch`

调用示例：
```
$data = [
    'ids' => [850306671308836864, 850306671308836865],
    'sortWith' => 'manual',
];
$service = SortingOutboundOrderService::getService('create_sorting_batch', $data);
$service->handle();
```

#### 完成分拣批次
- 传参：`id`
- 返回值：`OutboundOrderPickingBatch`

调用示例：
```
$data = [
    'id' => 850306671308836864,
];
$service = SortingOutboundOrderService::getService('finish_sorting_batch', $data);
$service->handle();
```

#### 扫描出库
- 传参：`id`、`order_items`、`actual_weight`、`actual_length`、`actual_width`、`actual_height`、`material_id`
- 返回值：`OutboundOrder`

调用示例：
```
$data = [
    'id' => 30001,
    'order_items' => [
        ['barcode' => 'BC123456', 'count' => 1],
    ],
    'actual_weight' => 1.2,
    'actual_length' => 20,
    'actual_width' => 15,
    'actual_height' => 10,
    'material_id' => 12,
];
$service = ScanOutboundOrderService::getService('scan_outbound_order', $data);
$service->handle();
```

#### 扣费/批量中转发货
- 传参：`id`
- 返回值：`OutboundOrder`

调用示例：
```
$data = [
    'id' => 30001,
];
$service = ChargeOutboundOrderService::getService('charge_outbound_order', $data);
$service->handle();
```

#### 确认 tracking
- 传参：`id`
- 返回值：`OutboundOrder`

调用示例：
```
$data = [
    'id' => 40001,
];
$service = ConfirmTrackingService::getService('confirm_tracking', $data);
$service->handle();
```
