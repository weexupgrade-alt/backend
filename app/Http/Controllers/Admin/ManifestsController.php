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
        $resources = Manifest::orderBy('created_at', 'desc')->paginate(request('perPage', 20));
        return $this->response($resources);
    }

    public function store()
    {
        $dhlOrders = OutboundOrder::getDHLOrdersWithoutManifests();
        // $osmOrders = OutboundOrder::getOSMOrdersWithoutManifests();

        // + $osmOrders['totalCount']
        if ($dhlOrders['totalCount'] == 0) {
            return $this->response(['redirect' => 'admin.manifests.index'], '无可生成Manifest的订单', 422);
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
        if (!$errorMessage && $manifest->hasUrl()) {
            $manifest->save();
        }

        if ($errorMessage) {
            return $this->response(['redirect' => 'admin.manifests.index'], $errorMessage, 422);
        }

        return $this->response(['redirect' => 'admin.manifests.index']);
    }
}
