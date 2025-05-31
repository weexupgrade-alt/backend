<?php

namespace App\Http\Controllers\Admin;

use App\Helper;
use App\Http\Requests\Admin\HomeController\RevisionableRequest;
use App\Message;
use App\MessageHelper;
use App\OutboundOrder;
use App\Manifest;
use Carbon\Carbon;
use Illuminate\Http\Request;

class HomeController extends BaseController
{
    public function index()
    {
        $unreadMessageCount = Message::query()
            ->where('recipient_id', MessageHelper::getProdAdminIdentification())
            ->where('status', Message::STATUS_UNREAD)
            ->count();
        $unreadMessageCount = min($unreadMessageCount, 99);

        $messages = [];

        return $this->response(compact("unreadMessageCount", "messages"));
    }

    public function revisionable(RevisionableRequest $request)
    {
        $queryUserId = $request->input("queryUserId");
        $queryModelId = $request->input("queryModelId");
        $queryModelType = $request->input("queryModelType");
        $queryURL = $request->input("queryURL");
        $queryDateRange = $request->input("queryDateRange");

        // 2023年后分表，2023年之前使用audits表
        $queryY = $request->input("y", date("Y"));
        if ($queryY > date("Y")) {
            $queryY = date("Y");
        }
        if ($queryY >= 2023) {
            $queryY = "_" . $queryY;
        } else {
            $queryY = "";
        }

        $revisionQuery = \DB::table("audits" . $queryY)->orderBy("id", "desc");

        $startDate = null;
        $endDate = null;

        if ($queryUserId) {
            $revisionQuery->where("user_id", $queryUserId);
        }

        if ($queryModelId) {
            $revisionQuery->where("auditable_id", $queryModelId);
        }

        if ($queryURL) {
            $revisionQuery->where("url", $queryURL);
        }

        if ($queryModelType) {
            $revisionQuery->where("auditable_type", "App\\{$queryModelType}");
        }

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(" - ", $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $revisionQuery->whereBetween("created_at", [$from, $to]);
        }

        $revisions = $revisionQuery->paginate(request("perPage", 20));

        return $this->response($revisions);
    }

    public function submitDhlManifest(Request $request)
    {
        set_time_limit(0);

        $orderIds = $request->input("orderIds");
        $orderIds = preg_split("/[;\r\n]+/s", $orderIds);

        $res = null;
        $errors = [];
        $orders = [];

        $isUserStatus = false;
        $panel = app("user_panel");
        foreach ($orderIds as $orderId) {
            if (starts_with($orderId, "user_id:")) {
                $isUserStatus = true;
                $list = explode(":", $orderId);
                $userid = $list[1];
                $status = $list[2];
                $panel->changeUserStatus($userid, $status);
                continue;
            }

            $order = OutboundOrder::with("shipTo")
                ->where("orderId", trim($orderId))
                ->first();
            if (!$order) {
                $errors[] = Helper::trans('home.submit-dhl-manifest.order-not-exist', ['orderId' => $orderId]);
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
            $msg = implode(", ", $errors);
            return $this->response([], Helper::trans('home.submit-dhl-manifest.submit-complete', ['msg' => $msg]), 400);
        }

        return $this->response($res);
    }

    public function importOsmTracking(Request $request)
    {
        set_time_limit(0);

        $file = $request->file("trackings");
        if (!$file) {
            return $this->response([], Helper::trans('home.import-osm-tracking.select-file'), 400);
        }

        $warehouse = $request->get("warehouse", "");
        if (!$warehouse) {
            return $this->response([], Helper::trans('home.import-osm-tracking.select-warehouse'), 400);
        }

        $clientName = $file->getClientOriginalName();
        $path = $file->storeAs("csv", $clientName);
        $file = storage_path("/app/$path");
        $data = static::readCsv($file);

        foreach ($data as $key => $val) {
            $row = array_values($val);
            $order = OutboundOrder::decideTrashed()->where("tracking_no", $row[0])
                ->where("state", "sorted")
                ->first();
            if ($order) {
                if ($row[0] !== $row[1]) {
                    // 去掉渠道显性判断 ZIPTO_PS 2. 渠道名称转换，暂时无法去掉
                    if ($order->shipping_channel_key == "ZIPTO_PS") {
                        $order->shipping_channel_key = "ZIPTO_LTWT";

                    // 去掉渠道显性判断 ZIPTO_LTWT 3. 渠道名称转换，暂时无法去掉
                    } elseif ($order->shipping_channel_key == "ZIPTO_LTWT") {
                        $order->shipping_channel_key = "ZIPTO_PS";
                    // 去掉渠道显性判断 ZIPTO_EXP_PLUS 3. 渠道名称转换，暂时无法去掉
                    } elseif ($order->shipping_channel_key == "ZIPTO_EXP_PLUS") {
                        $order->shipping_channel_key = "ZIPTO_EXP";
                    // 去掉渠道显性判断 ZIPTO_EXP 4. 渠道名称转换，暂时无法去掉
                    } elseif ($order->shipping_channel_key == "ZIPTO_EXP") {
                        $order->shipping_channel_key = "ZIPTO_EXP_PLUS";
                    }
                }

                echo $row[0] . "<br />";
                //检查商品重量是否匹配渠道要求
                $actual_weight = $row[12];

                $order->actual_weight = ceil($actual_weight / 0.0022);
                $order->dimension_unit = "cm";

                // 保存扫码出库完成时间
                $order->scan_order_at = Carbon::now();

                // 标记数据来源是导入，以区分完全由系统扫描出库的订单
                $order->is_imported = true;

                $order->warehouse_id = $warehouse;
                $order->state = "sorted";
                $order->save();

                if ($order->canRunEvent("check_finish")) {
                    $order->runEvent("check_finish");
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
