<?php

namespace App;

use App\Exceptions\LogicException;
use App\Jobs\Temu\ScanFormApply;
use App\Services\Internal\Logistics\Dhl;
use App\Traits\HasSnowflakePrimary;
use App\Traits\WordToPdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Manifest
 *
 * @property int                                                        $id
 * @property string|null                                                $domestic_url
 * @property string|null                                                $international_url
 * @property string|null                                                $temu_url
 * @property string                                                     $warehouse_code
 * @property \Illuminate\Support\Carbon|null                            $created_at
 * @property \Illuminate\Support\Carbon|null                            $updated_at
 * @property string|null                                                $osm_url
 * @property \Illuminate\Support\Carbon|null                            $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null                                              $audits_count
 */
// @codingStandardsIgnoreStart
class Manifest extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use WordToPdf;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'domestic_url',
        'international_url',
        'osm_url',
        'temu_url',
        'warehouse_code',
    ];


    public function hasUrl()
    {
        return $this->domestic_url || $this->international_url;
    }

    public static function getDHLWithOrders($orders, $isInternational = false): array
    {
        $orderPackingIds = $orders->map(function ($order) {
            return $order->dhl_packing_id . $order->dhl_packing_request_id;
        });

        if ($orderPackingIds->isEmpty()) {
            return [];
        }

        $res = Dhl::getManifests($orderPackingIds, $isInternational);

        $orders->each(function ($order) use ($res) {
            $packageId = $order->dhl_packing_id . $order->dhl_packing_request_id;
            if (in_array($packageId, $res['success']) || in_array($packageId, $res['manifested'])) {
                $order->dhl_packing_is_closeout = true;
                $order->save();
            }
        });

        // ["http://cdn-assets.zipto.cn/manifest/16169c7e-37b5-43eb-9b02-ede4d4d2b1ea-532935610629135007651.pdf"]
        Helper::WriteLog('zipto_sales', "[DHL] Url {$isInternational}: " . json_encode($res['url']));

        return $res['url'];
    }

    public function getOsmUrl($osmOrders)
    {
        $this->osm_url = $this->getOSMWithOrders($osmOrders);
    }

    protected function getOSMWithOrders($orders)
    {
        $warehouseCodes = Warehouse::columnList("code");
        $shippingList = ShippingChannel::all();
        $osmChannels = $shippingList->filter(function ($item) {
            $in = ['us_osm', 'us_exp'];
            return in_array(strtolower($item->class), $in);
        })->pluck('key')->toArray();
        $res = [];

        $orders->each(function ($order) {
            $order->osm_packing_is_closeout = true;
            $order->save();
        });

        $orders = $orders->groupBy('warehouse.code');

        foreach ($warehouseCodes as $code) {
            $ordersByCode = $orders->get($code);

            if (!$ordersByCode) {
                foreach ($osmChannels as $channel) {
                    $res[$code][$channel] = 0;
                }
            } else {
                $ordersByChannel = $ordersByCode->groupBy(
                    'shipping_channel_key'
                );
                foreach ($osmChannels as $channel) {
                    $res[$code][$channel] = $ordersByChannel->get($channel)
                        ? $ordersByChannel->get($channel)->count()
                        : 0;
                }
            }
        }

        return $this->generatePdfUrl($res);
    }

    private function generatePdfUrl($res)
    {
        $this->setTemplate('templates/osm-manifest.docx');

        $filename = 'OsmManifest-' . md5(md5(Carbon::now()->timestamp . rand(111111, 9999990)));
        $replaces = [
            'total' => 0,
            'utc_now' => Carbon::now('UTC'),
        ];

        // TODO: 可在shipping channel的配置文件中设置渠道为大包还是小包，此处自动根据大小包分别计算
        // 写死OSM manifest计算渠道为ZIPTO_LTWT ZIPTO_PS ZIPTO_EXP ZIPTO_EXP_PLUS ZIPTO_EXP_PLUS_SP
        foreach ($res as $code => $channel) {
            $replaces[strtolower($code) . '-small'] =
                array_get($channel, 'ZIPTO_LTWT', 0) +
                array_get($channel, 'ZIPTO_EXP', 0);
            $replaces[strtolower($code) . '-plus'] =
                array_get($channel, 'ZIPTO_PS', 0) +
                array_get($channel, 'ZIPTO_EXP_PLUS', 0) +
                array_get($channel, 'ZIPTO_EXP_PLUS_SP', 0);

            $replaces['total'] += array_sum($channel);
        }

        return $this->wordToPdf($replaces, $filename);
    }

    public function getDomesticUrlAttribute($domesticUrl): ?string
    {
        return Helper::ossUrl($domesticUrl);
    }

    public function setDomesticUrlAttribute($domesticUrl): void
    {
        $this->attributes['domestic_url']  = Helper::ossPath($domesticUrl);
    }

    public function getTemuUrlAttribute($temuUrl): ?string
    {
        return Helper::ossUrl($temuUrl);
    }

    public function setTemuUrlAttribute($temuUrl): void
    {
        $this->attributes['temu_url']  = Helper::ossPath($temuUrl);
    }

    public function getInternationalUrlAttribute($internationalUrl): ?string
    {
        return Helper::ossUrl($internationalUrl);
    }

    public function setInternationalUrlAttribute($internationalUrl): void
    {
        $this->attributes['international_url']  = Helper::ossPath($internationalUrl);
    }

    public function getOsmUrlAttribute($osmUrl): ?string
    {
        return Helper::ossUrl($osmUrl);
    }

    public function setOsmUrlAttribute($osmUrl): void
    {
        $this->attributes['osm_url']  = Helper::ossPath($osmUrl);
    }

    /**
     * 生成当前 Manifests
     *
     * @param  int  $warehouseId
     *
     * @return true|void
     * @throws LogicException
     * @author chengjiming
     */
    public static function createManifests(int $warehouseId)
    {
        $warehouseCode = Warehouse::find($warehouseId)->code;
        // 分发 Temu订单的 Manifest
        Helper::WriteLog('zipto_sales', '仓库 ' . $warehouseCode . ' [Temu] Manifests Url: 分发 ScanFormApply 开始');
        ScanFormApply::dispatch($warehouseCode, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:scan-form-apply');
        Helper::WriteLog('zipto_sales', '仓库 ' . $warehouseCode . ' [Temu] Manifests Url: 分发 ScanFormApply 完成');

        $dhlOrders = OutboundOrder::getDHLOrdersWithoutManifests($warehouseId);

        if ($dhlOrders['totalCount'] == 0) {
            Helper::WriteLog('zipto_sales', '仓库 ' . $warehouseCode . ' [DHL] Manifests Url: 无可生成Manifest的订单');
            return;
        }

        $domesticUrls = [];
        $domesticErrorMessage = '';
        try {
            $domesticUrls = Manifest::getDhlWithOrders($dhlOrders['domesticOrders'], false);
        } catch (\Exception $error) {
            $domesticErrorMessage = $error->getMessage();
        }

        $internationalUrls = [];
        $internationalErrorMessage = '';
        try {
            $internationalUrls = Manifest::getDhlWithOrders($dhlOrders['internationalOrders'], true);
        } catch (\Exception $error) {
            $internationalErrorMessage = $error->getMessage();
        }

        // 存在错误，返回错误内容
        if ($internationalErrorMessage && $domesticErrorMessage) {
            throw new LogicException(Helper::trans('manifest.create-manifests.international-or-domestic-error', [
                'internationalError' => $internationalErrorMessage,
                'domesticError'      => $domesticErrorMessage
            ]));
        }

        // 存在成功，保存manifest
        Helper::WriteLog('zipto_sales', '仓库 ' . $warehouseCode . ' [DHL] Manifests Url: 保存 Manifests');
        $manifest = new Manifest();
        if (count($domesticUrls) > 0 || count($internationalUrls) > 0) {
            if (count($domesticUrls) > count($internationalUrls)) {
                Helper::WriteLog('zipto_sales', '仓库 ' . $warehouseCode . ' [DHL] Manifests Url: 保存 domesticUrls' . \json_encode($domesticUrls));
                foreach ($domesticUrls as $key => $url) {
                    $manifest->warehouse_code = $warehouseCode;
                    $manifest->domestic_url = $url;
                    $manifest->international_url = isset($internationalUrls[$key]) ? $internationalUrls[$key] : null;
                    $manifest->save();
                }
            } else {
                Helper::WriteLog('zipto_sales', '仓库 ' . $warehouseCode . ' [DHL] Manifests Url: 保存 internationalUrls' . \json_encode($internationalUrls));
                foreach ($internationalUrls as $key => $url) {
                    $manifest->warehouse_code = $warehouseCode;
                    $manifest->domestic_url = isset($domesticUrls[$key]) ? $domesticUrls[$key] : null;
                    $manifest->international_url = $url;
                    $manifest->save();
                }
            }
        }

        return true;
    }
}
// @codingStandardsIgnoreEnd
