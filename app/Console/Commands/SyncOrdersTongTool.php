<?php

namespace App\Console\Commands;

use App\OutboundOrder;
use App\Warehouse;
use App\Commodity;
use Illuminate\Console\Command;
use App\Exceptions\LogicException;
use App\Services\ERP\TongToolService;

class SyncOrdersTongTool extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sync:orders-tongtool';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '从通途同步并创建订单到至美通后台';

    private $currentNextToken = null;
    private $service = null;
    private $orders = [];

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();

        $this->service = new TongToolService();
    }

    private function matchWarehouse($warehouseName)
    {
        // TODO 只支持1、2、3号仓库
        $warehouse = null;
        switch ($warehouseName) {
            case "USIL1":
                $warehouse = "IL1";
                break;
            case "USCA1":
                $warehouse = "CA1";
                break;
            case "USNC1":
                $warehouse = "NC1";
                break;
            default:
                $warehouse = null;
        }

        return Warehouse::byCode($warehouse);
    }

    private function syncOrders()
    {
        $response = $this->service->getOrderInfo($this->currentNextToken);

        if ($response->errorCode) {
            throw new \Exception($response->errorCode . ": " . $response->errorMessage);
        }

        $data = $response->data;
        if (count($data) > 1) {
            throw new \Exception("超过1条data返回值: " . json_encode($response));
        }

        $this->orders = $data[0]->orderArray;

        return $data[0]->nextToken;
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        // 最多获取100页
        for ($i = 0; $i < 100; $i++) {
            $nextToken = $this->syncOrders();

            foreach ($this->orders as $erpOrder) {
                $erpOrderId = $erpOrder->ttPacketId;
                $erpUserId = $erpOrder->apiParamArray[0]->apiValue;
                $userId = TongToolService::getDecodeUserId($erpUserId);

                // $userId = 80001;

                // 确认订单未创建
                $outboundOrder = OutboundOrder::query()
                    ->where('erp_order_id', $erpOrderId)
                    ->where('user_id', $userId)
                    ->first();

                if ($outboundOrder) {
                    continue;
                }

                // 匹配系统与ERP的产品
                $pickingItems = $erpOrder->pickingArray;
                $orderItems = [];
                $skuNotFound = [];
                $warehouseName = null;

                foreach ($pickingItems as $item) {
                    if ($warehouseName == null) {
                        $warehouseName = $item->warehouseName;
                    } elseif ($warehouseName != $item->warehouseName) {
                        $this->service->sendOrderResult(
                            $erpOrderId,
                            TongToolService::ERROR_WAREHOUSE_NOT_MATCH,
                            "不一致的仓库名称[$erpOrderId]: " . $warehouseName . " != " . $item->warehouseName
                        );
                        continue;
                    }

                    $warehouse = $this->matchWarehouse($warehouseName);
                    if (!$warehouse) {
                        $this->service->sendOrderResult(
                            $erpOrderId,
                            TongToolService::ERROR_WAREHOUSE_NOT_MATCH,
                            "无法匹配仓库[$erpOrderId]: " . $warehouseName
                        );
                        continue;
                    }

                    $commodity = Commodity::query()
                        ->where('user_id', $userId)
                        ->where('warehouse_id', $warehouse->id)
                        ->where('SKU', $item->sku)
                        // ->where('SKU', '022-05110123CPUS')
                        ->first();

                    if (!$commodity) {
                        $skuNotFound[] = $item->sku;
                        continue;
                    }

                    $row = [];
                    $row['commodity_id'] = $commodity->id;
                    $row['count'] = $item->quantity;
                    $orderItems[] = $row;
                }

                // 如果订单不存在并且订单内的sku与系统完全匹配则开始创建订单
                if (count($orderItems) != count($pickingItems)) {
                    $this->service->sendOrderResult(
                        $erpOrderId,
                        TongToolService::ERROR_SKU_NOT_FOUND,
                        "存在无法匹配的SKU[$erpOrderId]: " . implode(', ', $skuNotFound)
                    );
                    continue;
                }

                \DB::transaction(function () use ($erpOrder, $erpOrderId, $warehouse, $userId, $orderItems) {
                    // 创建订单
                    $outboundOrder = new OutboundOrder([
                        'erp_name' => 'tongtool',
                        'erp_order_id' => $erpOrderId,
                        'warehouse_id' => $warehouse->id,
                        'user_id' => $userId,
                        'ref_no' => '',
                        'shop_name' => '',
                        'package_type' => 'package',
                        'shipping_channel_key' => $erpOrder->shippingMethodCode,
                        'remark' => '',
                        'sku_info' => '',
                        'is_package' => false
                    ]);
                    $outboundOrder->save();

                    // 创建订单地址
                    $outboundOrder->shipTo()->create([
                        'contact_name' => $erpOrder->recipientName,
                        'country' => $erpOrder->recipientCountry,
                        'state' => $erpOrder->recipientState,
                        'city' => $erpOrder->recipientCity,
                        'street1' => $erpOrder->recipientAddress1,
                        'street2' => $erpOrder->recipientAddress2,
                        'postal_code' => $erpOrder->recipientPostalCode,
                        'phone' => $erpOrder->recipientTelephone,
                        'email' => $erpOrder->recipientEmail,
                    ]);

                    // 创建订单货物
                    $outboundOrder->items()->createMany($orderItems);

                    try {
                        $outboundOrder->runEvent('confirm');
                    } catch (LogicException $ex) {
                        $this->service->sendOrderResult(
                            $erpOrderId,
                            TongToolService::ERROR_SKU_NOT_FOUND,
                            $ex->getMessage()
                        );
                    }
                });
            }

            // 当前nextToken与获取的nextToken一致，已到末尾，没有更多订单
            if ($this->currentNextToken == $nextToken) {
                return;
            }

            $this->currentNextToken = $nextToken;
        }
    }
}
