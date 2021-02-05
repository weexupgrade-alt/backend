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
            // ['domestic_url' => [1,2,3], 'international_url' => [1,2,3]]
            $urls = Manifest::getDhlUrl($dhlOrders['domesticOrders'], $dhlOrders['internationalOrders']);
        } catch (\Exception $error) {
            $errorMessage = $error->getMessage();
        }

        if (!$errorMessage) {
            $manifest = new Manifest();
            $domesticUrls = $urls['domestic_url'];
            $internationalUrls = $urls['international_url'];

            if (count($domesticUrls) > 0 || count($internationalUrls) > 0) {
                if (count($domesticUrls) > count($internationalUrls)) {
                    foreach ($domesticUrls as $key => $url) {
                        $manifest->domestic_url = $url;
                        $manifest->international_url = isset($internationalUrls[$key]) ? $internationalUrls[$key] : null;
                        $manifest->save();
                    }
                } else {
                    foreach ($internationalUrls as $key => $url) {
                        $manifest->domestic_url = isset($domesticUrls[$key]) ? $domesticUrls[$key] : null;
                        $manifest->international_url = $url;
                        $manifest->save();
                    }
                }
            }
        }

        if ($errorMessage) {
            return $this->response(['redirect' => 'admin.manifests.index'], $errorMessage, 422);
        }

        return $this->response(['redirect' => 'admin.manifests.index']);
    }
}
