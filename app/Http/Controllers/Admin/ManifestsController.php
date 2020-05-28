<?php

namespace App\Http\Controllers\Admin;

use App\Manifest;
use App\OutboundOrder;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use DB;
use Log;

class ManifestsController extends Controller
{
    public function index()
    {
        $resources = Manifest::orderBy('created_at', 'desc')->paginate(50);
        return $this->response(compact('resources'));
    }

    public function store()
    {
        $dhlOrders = $this->dhlOrders();
        // $osmOrders = $this->osmOrders();

        // + $osmOrders['totalCount']
        if ($dhlOrders['totalCount'] == 0) {
            return redirect()->route('admin.manifests.index')->with('message', '无可生成Manifest的订单')->with('alert-class', 'danger');
        }

        $errorMessage = null;
        $manifest = new Manifest();

        // if ($osmOrders['totalCount'] > 0) {
            // TODO 涉及分仓 暂停OSM Manifest生成
            // $manifest->getOsmUrl($osmOrders['osmOrders']);
        // }

        try {
            $manifest->getDhlUrl($dhlOrders['domesticOrders'], $dhlOrders['internationalOrders']);
        } catch (\Exception $error) {
            $errorMessage = $error->getMessage();
        }

        // DHL和OSM有一个成功生成Manifests，保存
        // TODO 涉及分仓 暂停OSM Manifest生成
        // || $osmOrders['totalCount'] > 0
        if (!$errorMessage) {
            $manifest->save();
        }

        if ($errorMessage) {
            return redirect()->route('admin.manifests.index')->with('message', $errorMessage)->with('alert-class', 'danger');
        }

        return redirect()->route('admin.manifests.index')->with('message', '生成成功');
    }

    private function dhlOrders()
    {
        $orders = OutboundOrder::with('shipTo')
            ->whereNotNull('dhl_packing_id')
            ->where('is_imported', false)
            ->where('dhl_packing_is_closeout', false)
            ->get();

        foreach ($orders as $key => $order) {
            if ($order->order_type == 'outbound_order' && $order->state !== OutboundOrder::STATE_FINISHED) {
                unset($orders[$key]);
            }
        }

        $domesticOrders = $orders->filter(function ($order) {
            return $order->shipTo->country == 'US';
        });

        $internationalOrders = $orders->filter(function ($order) {
            return $order->shipTo->country != 'US';
        });

        return [
            'domesticOrders' => $domesticOrders,
            'internationalOrders' => $internationalOrders,
            'totalCount' => $orders->count()
        ];
    }

    private function osmOrders()
    {
        $osmChannels =  array_merge(
            array_keys(config('shipping.channel_osm')),
            array_keys(config('shipping.channel_exp'))
        );
        $states = [
            OutboundOrder::STATE_UNCHARGED,
            OutboundOrder::STATE_FINISHED
        ];

        $orders = OutboundOrder::with('warehouse')
            ->where('is_imported', false)
            ->where('osm_packing_is_closeout', false)
            ->whereIn('state', $states)
            ->whereIn('shipping_channel_key', $osmChannels)
            ->get();

        return [
            'osmOrders' => $orders,
            'totalCount' => $orders->count()
        ];
    }
}
