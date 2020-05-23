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
        return view('admin.index.index');
    }

    public function revisionable(Request $request)
    {
        $queryUserId = $request->input('queryUserId');
        $queryModelId = $request->input('queryModelId');
        $queryModelType = $request->input('queryModelType');
        $queryURL = $request->input('queryURL');
        $queryDateRange = $request->input('queryDateRange');

        $revisionQuery = Audit::orderBy("id", "desc");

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

        $revisions = $revisionQuery->paginate(50);

        return view(
            'admin.index.revision',
            compact(
                'revisions',
                'queryUserId',
                'queryModelId',
                'queryModelType',
                'queryURL',
                'queryDateRange',
                'startDate',
                'endDate'
            )
        );
    }

    public function submitDhlManifest(Request $request)
    {
        set_time_limit(0);

        if ($request->isMethod('post')) {
            $orderIds = $request->input('orderIds');
            $orderIds = preg_split('/[;\r\n]+/s', $orderIds);

            $errors = [];
            $orders = [];

            foreach ($orderIds as $orderId) {
                $order = OutboundOrder::with('shipTo')
                    ->where('orderId', trim($orderId))
                    ->first();
                if (!$order) {
                    $errors[] = "$orderId 订单不存在";
                    continue;
                }
                $orders[] = $order;
            }

            if (count($orders) > 0) {
                $manifest = new Manifest();
                $manifest->getDHLWithOrders(collect($orders));
            }

            if (count($errors) > 0) {
                $msg = implode(', ', $errors);
                Helper::flashMessage('提交完成. ' . $msg, 'error');
                return back();
            }

            Helper::flashMessage('提交完成.');
            return back();
        }

        return view('admin.index.submit-dhl-manifest');
    }

    public function importOsmTracking(Request $request)
    {
        set_time_limit(0);

        if ($request->isMethod('post')) {
            $file = $request->file('trackings');
            if (!$file) {
                Helper::flashMessage('请选择文件', 'danger');
                return back();
            }

            $warehouse = $request->get('warehouse', '');
            if (!$warehouse) {
                Helper::flashMessage('请选择仓库', 'danger');
                return back();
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
                        } elseif (
                            $order->shipping_channel_key == 'ZIPTO_LTWT'
                        ) {
                            $order->shipping_channel_key = 'ZIPTO_PS';
                        } elseif (
                            $order->shipping_channel_key == 'ZIPTO_EXP_PLUS'
                        ) {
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

            Helper::flashMessage('导入成功');
            return back();
        }

        return view('admin.index.import-osm-tracking');
    }

    public static function readCsv($fileName)
    {
        Helper::readCsv($fileName);
    }
}
