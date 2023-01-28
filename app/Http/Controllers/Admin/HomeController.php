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
