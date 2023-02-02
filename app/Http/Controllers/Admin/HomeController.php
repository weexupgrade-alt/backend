<?php

namespace App\Http\Controllers\Admin;

use App\Helper;
use App\OutboundOrder;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBoxItem;
use App\Manifest;
use App\Audit;
use Excel;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HomeController extends BaseController
{
    public function index()
    {
        $unreadMessageCount = 100;
        // $unreadMessageCount = \Auth::guard('admin')->user()->unreadMessageCount();

        $messages = [];
        // foreach (\Auth::guard('admin')->user()->unreadMessages(5) as $message) {
        //     $messages[] = \App\Helper::showMessage($message['content'], 45);
        // }

        return $this->response(compact('unreadMessageCount', 'messages'));
    }

    public function qiniuToken()
    {
        return $this->response(Helper::qiniuToken());
    }

    public function revisionable(Request $request)
    {
        $this->validate($request, [
            'queryUserId' => 'integer',
        ]);
        $queryUserId = $request->input('queryUserId');
        $queryModelId = $request->input('queryModelId');
        $queryModelType = $request->input('queryModelType');
        $queryURL = $request->input('queryURL');
        $queryDateRange = $request->input('queryDateRange');

        // 2023年后分表，2023年之前使用audits表
        $queryY = $request->input('y', date('Y'));
        if ($queryY > date('Y')) {
            $queryY = date('Y');
        }
        if ($queryY >= 2023) {
            $queryY = '_' . $queryY;
        } else {
            $queryY = '';
        }

        $revisionQuery = \DB::table("audits" . $queryY)->orderBy("id", "desc");

        $startDate = null;
        $endDate = null;

        if ($queryUserId) {
            $revisionQuery->where('user_id', $queryUserId);
        }

        if ($queryModelId) {
            $revisionQuery->where('auditable_id', $queryModelId);
        }

        if ($queryURL) {
            $revisionQuery->where('url', $queryURL);
        }

        if ($queryModelType) {
            $revisionQuery->where('auditable_type', "App\\{$queryModelType}");
        }

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $revisionQuery->whereBetween('created_at', [$from, $to]);
        }

        $revisions = $revisionQuery->paginate(request('perPage', 20));

        return $this->response($revisions);
    }

    public function submitDhlManifest(Request $request)
    {
        set_time_limit(0);

        $orderIds = $request->input('orderIds');
        $orderIds = preg_split('/[;\r\n]+/s', $orderIds);

        $res = null;
        $errors = [];
        $orders = [];

        $isUserStatus = false;
        $panel = app('user_panel');
        foreach ($orderIds as $orderId) {
            if (starts_with($orderId, "user_id:")) {
                $isUserStatus = true;
                $list = explode(':', $orderId);
                $userid = $list[1];
                $status = $list[2];
                $panel->changeUserStatus($userid, $status);
                continue;
            }

            $order = OutboundOrder::with('shipTo')
                ->where('orderId', trim($orderId))
                ->first();
            if (!$order) {
                $errors[] = "$orderId 订单不存在";
                continue;
            }
            $orders[] = $order;
        }

        if ($isUserStatus) {
            return $this->response();
        }

        if (count($orders) > 0) {
            $manifest = new Manifest();
            $res = $manifest->getDHLWithOrders(collect($orders), false);
        }

        if (count($errors) > 0) {
            $msg = implode(', ', $errors);
            return $this->response([], '提交完成. ' . $msg, 400);
        }

        return $this->response($res);
    }

    public function import82793BulkWarehouseEntries(Request $request)
    {
        set_time_limit(0);

        $file = $request->file('file');
        if (!$file) {
            return $this->response([], '请选择文件', 400);
        }

        $clientName = $file->getClientOriginalName();
        $path = $file->storeAs('csv', $clientName);
        $file = storage_path("/app/$path");
        $rawdata = static::readCsv($file);

        $entries = [];
        $notfoundSKUs = [];

        foreach ($rawdata as $item) {
            $item['tracking'] = trim($item['container']);
            $item['seal'] = trim($item['seal']);
            $item['sku'] = trim($item['item ref']);
            $item['qty'] = str_replace(',', '', trim($item['pieces']));

            if (empty($item['sku']) || empty($item['qty']) || empty($item['tracking']) || empty($item['seal'])) {
                $notfoundSKUs[] = $item;
                continue;
            }

            $seal = $item["seal"];
            if (!isset($entries[$seal])) {
                $tracking = $item["tracking"];
                if (!$tracking) {
                    foreach ($rawdata as $tmp) {
                        if ($tmp['seal'] == $seal && $tmp['tracking']) {
                            $tracking = $tmp['tracking'];
                        }
                    }
                    if (!$tracking) {
                        $notfoundSKUs[] = "tracking $tracking not match any seal";
                        continue;
                    }
                }
                $entries[$seal] = [
                    "tracking" => $tracking,
                    "seal" => $seal,
                    "boxes" => [
                        [
                            "sku" => $item["sku"],
                            "qty" => $item["qty"],
                        ]
                    ],
                ];
            } else {
                $entries[$seal]["boxes"][] = [
                    "sku" => $item["sku"],
                    "qty" => $item["qty"],
                ];
            }
        }
        $entries = array_values($entries);
        Helper::writeLog('import-82793-from-csv', json_encode($entries));

        foreach ($entries as $entry) {
            try {
                Helper::writeLog('import-82793-from-csv', '====> ' . json_encode($entry));
                $tracking = $entry["tracking"];
                $boxes = $entry["boxes"];

                $entry = \App\BulkWarehouseEntry::where('trackingNumber', $tracking)->first();

                if ($entry) {
                    Helper::writeLog('import-82793-from-csv', $entry->entryId . ' / ' . $tracking . ' 已存在，跳过创建...');
                    continue;
                }

                $skuNotfound = false;
                foreach ($boxes as $box) {
                    $count = \App\BulkCommodity::where("SKU", $box["sku"])->count();
                    if ($count != 1) {
                        Helper::writeLog('import-82793-from-csv', $box["sku"] . ' 不存在的SKU，跳过创建...');
                        $notfoundSKUs[] = [$box['sku'], $box['qty'], $entry['tracking'], $entry['seal']];
                        $skuNotfound = true;
                        break;
                    }
                }
                if ($skuNotfound) continue;

                \DB::transaction(function () use ($tracking, $boxes) {
                    $warehouseEntry = new \App\BulkWarehouseEntry([
                        "user_id" => 82793,
                        "is_official_shipper" => false,
                        "is_transport" => false,
                        "entry_type" => \App\BulkWarehouseEntry::TYPE_PARTLY,
                        "trackingNumber" => $tracking,
                        "warehouse_id" => 2,
                    ]);
                    $warehouseEntry->save();

                    foreach ($boxes as $index => $box) {
                        $entryBox = new \App\BulkWarehouseEntryBox(['boxId' => $index + 1]);
                        $entryBox->entry_id = $warehouseEntry->id;
                        $entryBox->save();

                        $commodity = \App\BulkCommodity::where("user_id", 82793)
                            ->where("SKU", $box["sku"])
                            ->first();
                        $boxItem = new \App\BulkWarehouseEntryBoxItem([
                            'commodity_id' => $commodity->id,
                            'count' => $box['qty']
                        ]);
                        $entryBox->items()->save($boxItem);

                        $warehouseEntry->boxes()->save($entryBox);
                    }

                    $warehouseEntry->runEvent("confirm_shipping");
                    Helper::writeLog('import-82793-from-csv', $warehouseEntry->entryId . " Confirmed...");
                });
            } catch (\Exception $exception) {
                Helper::writeLog('import-82793-from-csv', $exception->getMessage());
                Helper::writeLog('import-82793-from-csv', $exception->getTraceAsString());
                \App\Services\Notify\Feishu::sendNotifyText("import-82793-from-csv failed " . str_limit($exception->getTraceAsString(), 3000));
            }
        }

        if (!empty($notfoundSKUs)) {
            Helper::writeLog('import-82793-from-csv', json_encode($notfoundSKUs));
            return $this->response($notfoundSKUs, 'BulkWarehouseEntries SKUs Not Found.', 400);
        }

        return $this->response();
    }

    public function import82793BulkOutboundOrders(Request $request)
    {
        set_time_limit(0);

        $file = $request->file('file');
        if (!$file) {
            return $this->response([], '请选择文件', 400);
        }

        $clientName = $file->getClientOriginalName();
        $path = $file->storeAs('csv', $clientName);
        $file = storage_path("/app/$path");
        $rawdata =  static::readCsv($file);

        $orderinfos = [];
        $notfoundSKUs = [];

        foreach ($rawdata as $item) {
            $item['sku'] = trim($item['sku']);
            $item['qty'] = str_replace(',', '', trim($item['qty shipped']));
            $item['load_no'] = trim($item['load no.']);
            $item['tracking'] = trim($item['po#']);

            if (empty($item['sku']) || empty($item['qty']) || empty($item['tracking'])) {
                $notfoundSKUs[] = $item;
                continue;
            }

            $tracking = $item["tracking"];
            if (!isset($orderinfos[$tracking])) {
                $orderinfos[$tracking] = [
                    "load_no" => $item["load_no"],
                    // tracking=po number
                    // 一个tracking一个订单，如果有多行是相同tracking，则一行一个箱子
                    "tracking" => $tracking,
                    "boxes" => [
                        [
                            "sku" => $item["sku"],
                            "qty" => $item["qty"],
                        ]
                    ],
                ];
            } else {
                $orderinfos[$tracking]["boxes"][] = [
                    "sku" => $item["sku"],
                    "qty" => $item["qty"],
                ];
            }
        }
        $orderinfos = array_values($orderinfos);
        Helper::writeLog('import-82793-from-csv', json_encode($orderinfos));

        foreach ($orderinfos as $orderinfo) {
            try {
                Helper::writeLog('import-82793-from-csv', json_encode($orderinfo));

                $boxes = $orderinfo["boxes"];
                foreach ($boxes as $key => $box) {
                    $commodity = \App\BulkCommodity::query()
                        ->withoutDisabled()
                        ->where("SKU", $box["sku"])
                        ->where('user_id', 82793)
                        ->first();

                    if (!$commodity) {
                        Helper::writeLog('import-82793-from-csv', $box["sku"] . ' 不存在的SKU，跳过创建...');
                        $notfoundSKUs[] = [$box['sku'], $box['qty'], $orderinfo['tracking'], $orderinfo['load_no']];
                        continue;
                    }
                    $boxes[$key]['commodity_id'] = $commodity->id;
                }

                \DB::transaction(function () use ($orderinfo, $boxes) {
                    $label = "https://cdn-assets.iannil.net/20220925-82793-default-label.pdf";
                    $warehousecode = "PC Richards";
                    $addressData = [
                        "company_name" => "PC Richards",
                        "street1" => "150 Price Parkway",
                        "street2" => null,
                        "country" => "US",
                        "state" => "NY",
                        "city" => "Farmingdale",
                        "postal_code" => "11735"
                    ];

                    $tracking = $orderinfo["tracking"];
                    $loadno = $orderinfo["load_no"];

                    $deliveryBox = \App\BulkOutboundOrderDeliveryBox::where("tracking_no", $tracking)->first();
                    if ($deliveryBox) {
                        Helper::writeLog('import-82793-from-csv', $tracking . ' 已存在，跳过创建...');
                        return;
                    }

                    $order = new \App\BulkOutboundOrder();
                    $order->is_transport = false;
                    $order->warehouse_id = 2;
                    $order->user_id = 82793;
                    $order->type = "transfer";
                    // 1个托盘，用于计算自提费
                    $order->meta = ["tray_count" => 1];
                    $order->save();

                    $order = \App\BulkOutboundOrder::find($order->id);
                    $order->state = "waiting_for_ship";
                    $order->save();

                    $delivery = new \App\BulkOutboundOrderDelivery([
                        "sub_box_type" => false,
                        "shipping_channel_key" => 'truck',
                        "warehouse_code" => $warehousecode,
                        "third_part_order_id" => $loadno,
                        "reference_1" => $loadno,
                        // 自提
                        "custom_channel" => 1,
                    ]);

                    $order->deliveries()->save($delivery);
                    $deliveryAddress = new \App\OrderAddress($addressData);
                    $delivery->shipTo()->save($deliveryAddress);

                    foreach ($boxes as $box) {
                        $newBox = new \App\BulkOutboundOrderDeliveryBox();
                        $newBox->type = 'box';
                        $newBox->tracking_no = $tracking;
                        $newBox->label_image_url = $label;
                        $delivery->boxes()->save($newBox);

                        $deliveryItem = new \App\BulkOutboundOrderDeliveryItem([
                            'commodity_id' => $box['commodity_id'],
                            'count' => $box['qty'],
                        ]);
                        $delivery->items()->save($deliveryItem);

                        $boxItem = new \App\BulkOutboundOrderDeliveryBoxItem();
                        $boxItem->commodity_id = $box['commodity_id'];
                        $boxItem->count = $box['qty'];
                        $newBox->items()->save($boxItem);
                    }
                });
            } catch (\Exception $exception) {
                Helper::writeLog('import-82793-from-csv', $exception->getMessage());
                Helper::writeLog('import-82793-from-csv', $exception->getTraceAsString());
                \App\Services\Notify\Feishu::sendNotifyText("import-82793-from-csv failed " . str_limit($exception->getTraceAsString(), 3000));
            }
        }

        if (!empty($notfoundSKUs)) {
            Helper::writeLog('import-82793-from-csv', json_encode($notfoundSKUs));
            return $this->response($notfoundSKUs, 'BulkOutboundOrders SKUs Not Found.', 400);
        }

        return $this->response();
    }

    public function importOsmTracking(Request $request)
    {
        set_time_limit(0);

        $file = $request->file('trackings');
        if (!$file) {
            return $this->response([], '请选择文件', 400);
        }

        $warehouse = $request->get('warehouse', '');
        if (!$warehouse) {
            return $this->response([], '请选择仓库', 400);
        }

        $clientName = $file->getClientOriginalName();
        $path = $file->storeAs('csv', $clientName);
        $file = storage_path("/app/$path");
        $data = static::readCsv($file);

        foreach ($data as $key => $val) {
            $row = array_values($val);
            $order = OutboundOrder::decideTrashed()->where('tracking_no', $row[0])
                ->where('state', 'sorted')
                ->first();
            if ($order) {
                if ($row[0] !== $row[1]) {
                    if ($order->shipping_channel_key == 'ZIPTO_PS') {
                        $order->shipping_channel_key = 'ZIPTO_LTWT';
                    } elseif ($order->shipping_channel_key == 'ZIPTO_LTWT') {
                        $order->shipping_channel_key = 'ZIPTO_PS';
                    } elseif ($order->shipping_channel_key == 'ZIPTO_EXP_PLUS') {
                        $order->shipping_channel_key = 'ZIPTO_EXP';
                    } elseif ($order->shipping_channel_key == 'ZIPTO_EXP') {
                        $order->shipping_channel_key = 'ZIPTO_EXP_PLUS';
                    }
                }

                echo $row[0] . "<br />";
                //检查商品重量是否匹配渠道要求
                $actual_weight = $row[12];

                $order->actual_weight = ceil($actual_weight / 0.0022);
                $order->dimension_unit = 'cm';

                // 保存扫码出库完成时间
                $order->scan_order_at = Carbon::now();

                // 标记数据来源是导入，以区分完全由系统扫描出库的订单
                $order->is_imported = true;

                $order->warehouse_id = $warehouse;
                $order->state = 'sorted';
                $order->save();

                if ($order->canRunEvent('check_finish')) {
                    $order->runEvent('check_finish');
                }
            }
        }

        return $this->response();
    }

    public static function readCsv($fileName)
    {
        return Helper::readCsv($fileName);
    }
}
