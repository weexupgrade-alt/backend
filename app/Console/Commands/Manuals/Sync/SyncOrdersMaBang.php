<?php

namespace App\Console\Commands\Manuals\Sync;

use App\Helper;
use App\User;
use App\Commodity;
use App\OutboundOrder;
use App\OrderAddress;
use App\OrderItem;
use Illuminate\Console\Command;
use App\Services\ERP\MaBangService;
use Illuminate\Support\Facades\DB;
use Storage;

class SyncOrdersMaBang extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:sync:orders-mabang';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '从马帮同步并创建订单到至美通后台';

    private $orders = [];

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $this->warn('该服务已停用');
        return;
        Helper::WriteLog('mabang_get_order_info', 'MaBang Service...');

        $maxPage = 100;

        $users = User::where('erp_name', User::ERP_MABANG)->where('erp_account_id', '>', 0)->get();

        $mabangService = new MaBangService();

        foreach ($users as $user) {
            $page = 1;

            while ($page <= $maxPage) {
                Helper::WriteLog('mabang_get_order_info', $user->id . ", AccessToken: " . $user->erp_access_token . ", Page: " . $page);

                $res = $mabangService->getOrderInfo($user, $page);

                if (!$res || $res->code != 10021 || $res->page <= 0) {
                    break;
                }

                $page++;
                $maxPage = $res->page;
                $orders = $res->data->order;

                if (empty($orders)) {
                    break;
                }

                foreach ($orders as $val) {
                    try {
                        if (isset($val->msg)) {
                            Helper::WriteLog('mabang_get_order_info_error', $val->msg);
                            continue;
                        }

                        // 是否已经存在order
                        $outboundOrder = OutboundOrder::where('erp_name', User::ERP_MABANG)
                            ->where('erp_order_id', $val->orderId)
                            ->where('user_id', $user->id)
                            ->first();

                        if ($outboundOrder) {
                            if ($outboundOrder->state == OutboundOrder::STATE_DRAFT) {
                                Helper::WriteLog('mabang_get_order_info', $val->orderId . " confirm...");
                                $outboundOrder->runEvent('confirm');
                            } else {
                                Helper::WriteLog('mabang_get_order_info_error', $val->orderId . " exists...");
                            }
                            continue;
                        }

                        // 判断sku是否存在
                        $orderItems = $val->orderItem;
                        $items = [];
                        $uniqSKUs = [];
                        foreach ($orderItems as $item) {
                            $uniqSKUs[] = $item->stockSku;

                            $commodity = Commodity::where('SKU', $item->stockSku)
                                ->where('user_id', $user->id)
                                ->first();

                            if (!$commodity) {
                                $commodity = Commodity::where('platformSKU', 'like', '%' . $item->stockSku . '%')
                                    ->where('user_id', $user->id)
                                    ->first();
                            }

                            if ($commodity) {
                                if (!isset($items[$commodity->id])) {
                                    $items[$commodity->id] = ['count' => 0];
                                }
                                $items[$commodity->id]['commodity_id'] = $commodity->id;
                                $items[$commodity->id]['count'] += $item->quantity;
                            }
                        }

                        // 如果订单不存在并且订单内的sku与系统完全匹配则开始创建订单
                        $uniqSKUCount = count(array_unique($uniqSKUs));
                        $itemsCount = count($items);
                        if ($itemsCount != $uniqSKUCount || $itemsCount == 0 || $uniqSKUCount == 0) {
                            Helper::WriteLog('mabang_get_order_info_error', $val->orderId . "Mabang items count " . $uniqSKUCount . " Not equal to Zipto items count" . count($items));
                            continue;
                        }

                        // 邮编和国家代码不存在则不创建订单
                        if (!$val->postCode || !$val->countryCode) {
                            Helper::WriteLog('mabang_get_order_info_error', $val->orderId . "Mabang postal_code or country is null." . json_encode($val));
                            continue;
                        }

                        $shippingChannelKey = $val->tWarehourseCode;

                        if ($shippingChannelKey == 'UPS_Exp_Mail_Innovation_Exp+') {
                            $shippingChannelKey = 'UPS_Expedited_Mail_Innovation_Exp+';
                        } else if ($shippingChannelKey == 'UPS_Exp_Mail_Innovation_Exp') {
                            $shippingChannelKey = 'UPS_Expedited_Mail_Innovation_Exp';
                        } else if ($shippingChannelKey == 'DHL eCommerce Ground') {
                            $shippingChannelKey = 'DHL_EC_Ground';
                        } else if ($shippingChannelKey == 'HL_GM_Packet_Priority') {
                            $shippingChannelKey = 'DHL_GM_Packet_Priority';
                        }

                        DB::transaction(function () use ($val, $shippingChannelKey, $user, $items)
                        {
                            $order = new OutboundOrder([
                                'erp_name' => User::ERP_MABANG,
                                'erp_order_id' => $val->orderId,
                                'ref_no' => '',
                                'shop_name' => '',
                                'package_type' => 'package',
                                'shipping_channel_key' => $shippingChannelKey,
                                'remark' => '',
                                'sku_info' => '',
                                'is_package' => false
                            ]);
                            $order->user_id = $user->id;
                            $order->save();

                            $address = new OrderAddress([
                                'contact_name' => $val->buyerName,
                                'country' => $val->countryCode,
                                'state' => $val->province,
                                'city' => $val->city,
                                'street1' => $val->street1,
                                'street2' => $val->street2,
                                'postal_code' => $val->postCode,
                                'phone' => $val->phone1,
                                'email' => $val->email,
                            ]);
                            $order->shipTo()->save($address);

                            foreach ($items as $v) {
                                $id = $v['commodity_id'];
                                $count = $v['count'];
                                $orderItem = new OrderItem();
                                $orderItem->commodity_id = $id;
                                $orderItem->count = $count;
                                $order->items()->save($orderItem);
                            }

                            if ($order->items->count() == count($items)) {
                                $order->runEvent('confirm');
                            }
                        });

                    } catch (\Exception $e) {
                        Helper::WriteLog('mabang_get_order_info_error', "message:" . $val->orderId . " " . $e->getMessage() . " " . json_encode($val));
                    }
                }
                Helper::WriteLog('mabang_get_order_info', 'errocode:' . $res->code . ", message:" . $res->msg);
            }
        }
    }
}
