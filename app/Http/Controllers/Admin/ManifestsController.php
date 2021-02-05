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

        if ($dhlOrders['totalCount'] == 0) {
            return $this->response(['redirect' => 'admin.manifests.index'], '无可生成Manifest的订单', 422);
        }

        $errorMessage = null;

        try {
            $urls = Manifest::getDhlUrl($dhlOrders['domesticOrders'], $dhlOrders['internationalOrders']);
        } catch (\Exception $error) {
            $errorMessage = $error->getMessage();
        }

        if (!$errorMessage) {
            $manifest = new Manifest();
            foreach ($urls as $key => $url) {
                $manifest->domestic_url = isset($url['domestic_url'][$key]) ? $url['domestic_url'][$key] : null;
                $manifest->international_url = isset($url['international_url'][$key]) ? $url['international_url'][$key] : null;
                $manifest->save();
            }
        }

        if ($errorMessage) {
            return $this->response(['redirect' => 'admin.manifests.index'], $errorMessage, 422);
        }

        return $this->response(['redirect' => 'admin.manifests.index']);
    }
}
