<?php

namespace App;

use App\Services\Logistics\Dhl;
use App\Traits\WordToPdf;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Manifest
 *
 * @property int $id
 * @property string|null $domestic_url
 * @property string|null $international_url
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $osm_url
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Manifest newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Manifest newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Manifest query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Manifest whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Manifest whereDomesticUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Manifest whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Manifest whereInternationalUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Manifest whereOsmUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Manifest whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class Manifest extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use WordToPdf;

    public function getDhlUrl($domesticOrders, $internationalOrders)
    {
        $this->domestic_url = $this->getDhlWithOrders($domesticOrders);
        $this->international_url = $this->getDhlWithOrders(
            $internationalOrders
        );
    }

    public function getDHLWithOrders($orders)
    {
        $orderPackingIds = $orders->map(function ($order) {
            return $order->dhl_packing_id . $order->dhl_packing_request_id;
        });

        if ($orderPackingIds->isEmpty()) {
            return null;
        }

        $url = Dhl::getManifests($orderPackingIds);

        $orders->each(function ($order) {
            $order->dhl_packing_is_closeout = true;
            $order->save();
        });

        return $url;
    }

    public function getOsmUrl($osmOrders)
    {
        $this->osm_url = $this->getOSMWithOrders($osmOrders);
    }

    protected function getOSMWithOrders($orders)
    {
        $warehouseCodes = Warehouse::columnList("code");
        $osmChannels = array_merge(
            array_keys(config('shipping.channel_osm')),
            array_keys(config('shipping.channel_exp'))
        );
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

        $filename =
            'OsmManifest-' .
            md5(md5(Carbon::now()->timestamp . rand(111111, 9999990)));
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
}
