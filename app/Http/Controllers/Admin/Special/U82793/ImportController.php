<?php

namespace App\Http\Controllers\Admin\Special\U82793;

use App\Helper;
use App\Http\Controllers\Admin\BaseController;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Http\Request;

/**
 * @deprecated
 *
 */
class ImportController extends BaseController
{
    public const USER_ID = 82793;
    public const WAREHOUSE_ID = 2;
    public const WAREHOUSE_CODE = "PC Richards";
    public const SHIPPING_CHANNEL_KEY = "truck";
    public const IS_CUSTOM_CHANNEL = 1;
    public const IS_TRANSPORT = false;
    public const ORDER_TYPE = "transfer";
    public const ENTRY_TYPE = "partly";
    public const ORDER_STATE = "waiting_for_ship";
    public const TRAY_COUNT = 1;
    public const DEFAULT_LABEL_URL = "https://cdn-assets.iannil.net/20220925-82793-default-label.pdf";
    public const ORDER_ADDRESS = [
        "company_name" => "PC Richards",
        "street1" => "150 Price Parkway",
        "street2" => null,
        "country" => "US",
        "state" => "NY",
        "city" => "Farmingdale",
        "postal_code" => "11735"
    ];

    public static function readCsv($fileName)
    {
        return Helper::readCsv($fileName);
    }

    private function getLines($file)
    {
        $clientName = $file->getClientOriginalName();
        $path = $file->storeAs("csv", $clientName);
        $file = storage_path("/app/$path");
        return static::readCsv($file);
    }

    private function prepareEntryData($raw, $errors)
    {
        foreach ($raw as $item) {
            $row = [
                "tracking" => trim(array_get($item, "container")),
                "seal" => trim(array_get($item, "seal")),
                "sku" => trim(array_get($item, "item ref")),
                "qty" => (int)str_replace(",", "", trim(array_get($item, "pieces"))),
            ];

            if (empty($row["sku"]) || empty($row["qty"]) || empty($row["tracking"]) || empty($row["seal"])) {
                $errors[] = [
                    "data" => $row,
                    "error" => "sku, qty, tracking, seal can not be empty",
                ];
                continue;
            }

            if ($row["qty"] <= 0) {
                $errors[] = [
                    "data" => $row,
                    "error" => "qty must be a positive integer",
                ];
                continue;
            }

            $seal = $row["seal"];
            if (!isset($entries[$seal])) {
                $tracking = $row["tracking"];
                if (!$tracking) {
                    foreach ($raw as $tmp) {
                        if ($tmp["seal"] == $seal && $tmp["tracking"]) {
                            $tracking = $tmp["tracking"];
                        }
                    }
                    if (!$tracking) {
                        $errors[] = [
                            "data" => $row,
                            "error" => "tracking $tracking can't match any seal",
                        ];
                        continue;
                    }
                }
                $entries[$seal] = [
                    "tracking" => $tracking,
                    "seal" => $seal,
                    "boxes" => [
                        [
                            "sku" => $row["sku"],
                            "qty" => $row["qty"],
                        ]
                    ],
                ];
            } else {
                $entries[$seal]["boxes"][] = [
                    "sku" => $row["sku"],
                    "qty" => $row["qty"],
                ];
            }
        }

        $entries = array_values($entries);
        Helper::writeLog("import-" . static::USER_ID . "-from-csv", json_encode($entries));
        return [$entries, $errors];
    }

    private function getUnavailableEntrySKU($boxes, $entry, $errors)
    {
        $notfound = false;

        foreach ($boxes as $box) {
            $count = \App\Commodity::where("SKU", $box["sku"])->count();
            if ($count != 1) {
                Helper::writeLog("import-" . static::USER_ID . "-from-csv", $box["sku"] . " 不存在的SKU，跳过创建...");
                $errors[] = [
                    "data" => [
                        "sku" => $box["sku"],
                        "qty" => $box["qty"],
                        "tracking" => $entry["tracking"],
                        "seal" => $entry["seal"]
                    ],
                    "error" => $box["sku"] . " 不存在的SKU, Count [{$count}]",
                ];
                $notfound = true;
                break;
            }
        }
        return [$notfound, $errors];
    }

    private function prepareOrderData($raw, $errors)
    {
        foreach ($raw as $item) {
            $row = [
                "sku" => trim($item["sku"]),
                "qty" => (int)str_replace(",", "", trim($item["qty shipped"])),
                "load_no" => trim($item["load no."]),
                "tracking" => trim($item["po#"]),
            ];

            if (empty($row["sku"]) || empty($row["qty"]) || empty($row["tracking"])) {
                $errors[] = [
                    "data" => $row,
                    "error" => "sku, qty, tracking can not be empty",
                ];
                continue;
            }

            if ($row["qty"] <= 0) {
                $errors[] = [
                    "data" => $row,
                    "error" => "qty must be a positive integer",
                ];
                continue;
            }

            $tracking = $row["tracking"];
            if (!isset($orders[$tracking])) {
                $orders[$tracking] = [
                    "load_no" => $row["load_no"],
                    // tracking=po number
                    // 一个tracking一个订单，如果有多行是相同tracking，则一行一个箱子
                    "tracking" => $tracking,
                    "boxes" => [
                        [
                            "sku" => $row["sku"],
                            "qty" => $row["qty"],
                        ]
                    ],
                ];
            } else {
                $orders[$tracking]["boxes"][] = [
                    "sku" => $row["sku"],
                    "qty" => $row["qty"],
                ];
            }
        }

        $orders = array_values($orders);
        Helper::writeLog("import-" . static::USER_ID . "-from-csv", json_encode($orders));
        return [$orders, $errors];
    }

    private function getUnavailableOrderSKU($boxes, $order, $errors)
    {
        $notfound = false;
        foreach ($boxes as $key => $box) {
            $commodity = \App\Commodity::query()
                ->withoutDisabled()
                ->where("SKU", $box["sku"])
                ->where("user_id", static::USER_ID)
                ->first();

            if (!$commodity) {
                Helper::writeLog("import-" . static::USER_ID . "-from-csv", $box["sku"] . " 不存在的SKU，跳过创建...");
                $errors[] = [
                    "data" => [
                        "sku" => $box["sku"],
                        "qty" => $box["qty"],
                        "tracking" => $order["tracking"],
                        "load_no" => $order["load_no"]
                    ],
                    "error" => $box["sku"] . " 不存在的SKU",
                ];
                $notfound = true;
                break;
            }
            $boxes[$key]["commodity_id"] = $commodity->id;
        }

        return [$notfound, $boxes, $errors];
    }

    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * @throws \Throwable
     * @outdated
     */
    public function importBulkWarehouseEntries(Request $request)
    {
        Helper::deprecatedLog('importBulkWarehouseEntries');
        set_time_limit(0);
        \App\Services\Internal\Notify\Feishu::sendNotifyText("import-" . static::USER_ID . "-from-csv importBulkWarehouseEntries started...", Feishu::LEVEL_INFO, [
            Feishu::TAG_BULK_OUTBOUND_ORDER,
        ]);

        $file = $request->file("file");
        if (!$file) {
            return $this->response([], "请选择文件", 400);
        }

        $errors = [];
        $rawdata = $this->getLines($file);
        list($entries, $errors) = $this->prepareEntryData($rawdata, $errors);

        foreach ($entries as $entry) {
            try {
                Helper::writeLog("import-" . static::USER_ID . "-from-csv", "====> " . json_encode($entry));
                $tracking = $entry["tracking"];
                $boxes = $entry["boxes"];

                $entryBefore = \App\InboundOrder::where("trackingNumber", $tracking)->first();

                if ($entryBefore) {
                    Helper::writeLog("import-" . static::USER_ID . "-from-csv", $entryBefore->entryId . " / " . $tracking . " 已存在，跳过创建...");
                    continue;
                }

                list($notfound, $errors) = $this->getUnavailableEntrySKU($boxes, $entry, $errors);
                if ($notfound) {
                    continue;
                }

                \DB::transaction(function () use ($tracking, $boxes) {
                    $warehouseEntry = new \App\InboundOrder([
                        "user_id" => static::USER_ID,
                        "warehouse_id" => static::WAREHOUSE_ID,
                        "is_transport" => static::IS_TRANSPORT,
                        "entry_type" => static::ENTRY_TYPE,
                        "is_official_shipper" => false,
                        "trackingNumber" => $tracking,
                    ]);
                    $warehouseEntry->save();

                    foreach ($boxes as $index => $box) {
                        $entryBox = new \App\InboundOrderBox(["boxId" => $index + 1]);
                        $entryBox->entry_id = $warehouseEntry->id;
                        $entryBox->save();

                        $commodity = \App\Commodity::where("user_id", static::USER_ID)
                            ->where("SKU", $box["sku"])
                            ->first();
                        $boxItem = new \App\InboundOrderBoxItem([
                            "commodity_id" => $commodity->id,
                            "count" => $box["qty"]
                        ]);
                        $entryBox->items()->save($boxItem);

                        $warehouseEntry->boxes()->save($entryBox);
                    }

                    $warehouseEntry->runEvent("confirm_shipping");
                    Helper::writeLog("import-" . static::USER_ID . "-from-csv", $warehouseEntry->entryId . " Confirmed...");
                });
            } catch (\Exception $exception) {
                Helper::writeLog("import-" . static::USER_ID . "-from-csv", $exception->getMessage());
                Helper::writeLog("import-" . static::USER_ID . "-from-csv", $exception->getTraceAsString());
                \App\Services\Internal\Notify\Feishu::sendNotifyText("import-" . static::USER_ID . "-from-csv failed " . str_limit($exception->getTraceAsString(), 3000), Feishu::LEVEL_ERROR, [
                    Feishu::TAG_BULK_OUTBOUND_ORDER,
                ]);
            }
        }

        \App\Services\Internal\Notify\Feishu::sendNotifyText("import-" . static::USER_ID . "-from-csv importBulkWarehouseEntries ended...", Feishu::LEVEL_INFO, [
            Feishu::TAG_BULK_OUTBOUND_ORDER,
        ]);

        if (!empty($errors)) {
            Helper::writeLog("import-" . static::USER_ID . "-from-csv", json_encode($errors));
            return $this->response($errors, "BulkWarehouseEntries SKUs Not Found.", 400);
        }

        return $this->response();
    }

    /**
     * @deprecated
     * 该用户22年之后，已经没有通过这里的逻辑来导入订单了
     * 可以视为已废弃，日后有必要再来处理
     */
    public function importBulkOutboundOrders(Request $request)
    {
        Helper::deprecatedLog('importBulkOutboundOrders');
        set_time_limit(0);
        \App\Services\Internal\Notify\Feishu::sendNotifyText("import-" . static::USER_ID . "-from-csv importBulkOutboundOrders started...", Feishu::LEVEL_INFO, [
            Feishu::TAG_BULK_OUTBOUND_ORDER,
        ]);

        $file = $request->file("file");
        if (!$file) {
            return $this->response([], "请选择文件", 400);
        }

        $errors = [];
        $rawdata = $this->getLines($file);
        list($orders, $errors) = $this->prepareOrderData($rawdata, $errors);

        foreach ($orders as $order) {
            try {
                Helper::writeLog("import-" . static::USER_ID . "-from-csv", json_encode($order));

                $boxes = $order["boxes"];
                list($notfound, $boxes, $errors) = $this->getUnavailableOrderSKU($boxes, $order, $errors);
                if ($notfound) {
                    continue;
                }

                \DB::transaction(function () use ($order, $boxes) {
                    $tracking = $order["tracking"];
                    $loadno = $order["load_no"];

                    $deliveryBox = \App\OutboundOrderDeliveryBox::where("tracking_no", $tracking)->first();
                    if ($deliveryBox) {
                        Helper::writeLog("import-" . static::USER_ID . "-from-csv", $tracking . " 已存在，跳过创建...");
                        return;
                    }

                    $order = new \App\BulkOutboundOrder();
                    $order->is_transport = static::IS_TRANSPORT;
                    $order->warehouse_id = static::WAREHOUSE_ID;
                    $order->user_id = static::USER_ID;
                    $order->order_type = static::ORDER_TYPE;
                    $order->meta = ["tray_count" => static::TRAY_COUNT];
                    $order->save();

                    $order = \App\BulkOutboundOrder::find($order->id);
                    $order->state = static::ORDER_STATE;
                    $order->save();

                    $delivery = new \App\OutboundOrderDelivery([
                        "sub_box_type" => false,
                        "shipping_channel_key" => static::SHIPPING_CHANNEL_KEY,
                        "warehouse_code" => static::WAREHOUSE_CODE,
                        "custom_channel" => static::IS_CUSTOM_CHANNEL,
                        "third_part_order_id" => $loadno,
                        "reference_1" => $loadno,
                    ]);

                    $order->deliveries()->save($delivery);/** @phpstan-ignore-line */
                    $deliveryAddress = new \App\OrderAddress(static::ORDER_ADDRESS);
                    $delivery->shipTo()->save($deliveryAddress);  /** @phpstan-ignore-line */

                    foreach ($boxes as $box) {
                        $newBox = new \App\OutboundOrderDeliveryBox();
                        $newBox->type = "box";
                        $newBox->tracking_no = $tracking;
                        $newBox->label_image_url = static::DEFAULT_LABEL_URL;
                        $delivery->boxes()->save($newBox); /** @phpstan-ignore-line */

                        $deliveryItem = new \App\OutboundOrderDeliveryItem([
                            "commodity_id" => $box["commodity_id"],
                            "count" => $box["qty"],
                        ]);
                        /** @psalm-suppress InvalidArgument */
                        $delivery->items()->save($deliveryItem); /** @phpstan-ignore-line */

                        $boxItem = new \App\OutboundOrderDeliveryBoxItem();
                        $boxItem->commodity_id = $box["commodity_id"];
                        $boxItem->count = $box["qty"];
                        /** @psalm-suppress InvalidArgument */
                        $newBox->items()->save($boxItem);
                    }
                });
            } catch (\Exception $exception) {
                Helper::writeLog("import-" . static::USER_ID . "-from-csv", $exception->getMessage());
                Helper::writeLog("import-" . static::USER_ID . "-from-csv", $exception->getTraceAsString());
                \App\Services\Internal\Notify\Feishu::sendNotifyText("import-" . static::USER_ID . "-from-csv failed " . str_limit($exception->getTraceAsString(), 3000), Feishu::LEVEL_ERROR, [
                    Feishu::TAG_BULK_OUTBOUND_ORDER
                ]);
            }
        }

        \App\Services\Internal\Notify\Feishu::sendNotifyText("import-" . static::USER_ID . "-from-csv importBulkOutboundOrders ended...", Feishu::LEVEL_INFO, [
            Feishu::TAG_BULK_OUTBOUND_ORDER,
        ]);

        if (!empty($errors)) {
            Helper::writeLog("import-" . static::USER_ID . "-from-csv", json_encode($errors));
            return $this->response($errors, "BulkOutboundOrders SKUs Not Found.", 400);
        }

        return $this->response();
    }
}
