<?php

namespace App\Http\Controllers\Admin;

use App\Manifest;
use App\OutboundOrder;
use App\Http\Controllers\Controller;
use Helper;
use App\Exceptions\LogicException;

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

        $domesticErrorMessage = null;
        $domesticUrls = [];
        try {
            $domesticUrls = Manifest::getDhlWithOrders($dhlOrders['domesticOrders'], false);
        } catch (\Exception | LogicException $error) {
            $domesticErrorMessage = $error->getMessage();
        }

        $internationalErrorMessage = null;
        $internationalUrls = [];
        try {
            $internationalUrls = Manifest::getDhlWithOrders($dhlOrders['internationalOrders'], true);
        } catch (\Exception | LogicException $error) {
            $internationalErrorMessage = $error->getMessage();
        }

        // 存在成功，保存manifest
        if (!$domesticErrorMessage || !$internationalErrorMessage) {
            $manifest = new Manifest();
            Helper::WriteLog('zipto_sales', "[DHL] Manifests: " . json_encode([
                'domestic' => [$domesticUrls, $domesticErrorMessage],
                'international' => [$internationalUrls, $internationalErrorMessage],
            ]));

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

        // 存在错误，返回错误内容
        if ($domesticErrorMessage || $internationalErrorMessage) {
            return $this->response(['redirect' => 'admin.manifests.index'], implode('; ', [$domesticErrorMessage, $internationalErrorMessage]), 422);
        }

        // 完全成功，正常返回
        return $this->response(['redirect' => 'admin.manifests.index']);
    }
}
