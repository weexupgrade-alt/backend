<?php

namespace App\Traits;

use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\Services\Business\Charge\Manager\ChargeManager;
use App\Services\Business\Charge\Cache\OutboundOrderPriceTableCacheService;
use App\Services\Internal\Notify\Feishu;
use Exception;
use Illuminate\Support\Facades\Cache;

trait HasPriceTable
{
    protected OutboundOrderPriceTableCacheService|null $cacheService = null;

    /**
     * 对于出库单，获得缓存的价格表
     */
    public function getCachedPriceTable(): ?array
    {
        try {
            if (!$this->cacheService) {
                $cacheService = new OutboundOrderPriceTableCacheService();
                $this->cacheService = $cacheService;
            } else {
                $cacheService = $this->cacheService;
            }
            $cachedPriceTable = $cacheService->getCachedPriceTable($this->id);

            if ($cachedPriceTable) {
                Helper::writeLog("outbound_price_table_cache", "从缓存中获得价格表, id: {$this->id}");
                return $cachedPriceTable;
            }

            Helper::writeLog("outbound_price_table_cache", "没有从缓存中获得价格表, id: {$this->id}");
            // 缓存不存在，计算并缓存
            $priceTable = $this->getPriceTable();
            $cacheService->cachePriceTable($this->id, $priceTable);

            return $priceTable;
        } catch (Exception $e) {
            $message = "获取缓存价格表失败: " . $e->getMessage() . ", outbound_order_id: {$this->id}"; //@codingStandardsIgnoreLine
            Helper::writeLog("outbound_price_table_cache", $message);
            Feishu::sendNotifyText($message, Feishu::LEVEL_WARN);
            return null;
        }
    }

    public function getPriceTableAttribute()
    {
        // 如果这个订单已经有价格表了，就直接返回
        if (isset($this->attributes['price_table']) && $this->attributes['price_table']) {
            return json_decode($this->attributes['price_table'], true);
        } else {
            // 出库单，尝试从缓存中获取
            if ($this instanceof OutboundOrder && config('cache.outbound_order_cache.enabled')) {
                // 如果用户有配置 erp，启用缓存
                // @var \App\User $user
                $user = $this->user;
                if ($user && $user->erp_names && !empty($user->erp_names)) {
                    $cachedPriceTable = $this->getCachedPriceTable();
                    if ($cachedPriceTable) {
                        Helper::writeLog("outbound_price_table_cache", "用户 {$this->user_id} 在ERP配置中，使用缓存价格表, order_id: {$this->id}");
                        return $cachedPriceTable;
                    }
                }

                // 走到这里，用户没有配置 erp 或者 缓存不存在。 还是实时计算 以及 构建缓存， 继续对比是否一致是否有差异
                $priceTable = $this->getPriceTable();
                $cachedPriceTable = $this->getCachedPriceTable();
                Helper::writeLog("outbound_price_table_cache", [
                    'cached_price_table' => $cachedPriceTable,
                    'real_time_price_table' => $priceTable
                ]);
                if (json_encode($cachedPriceTable) != json_encode($priceTable)) {
                    // 原子锁
                    $lockKey = "outbound_price_table_cache_check_{$this->id}";
                    $lock = Cache::lock($lockKey, 20);
                    if ($lock->get()) {
                        $message = "价格表不一致, id: {$this->id}, 计算的价格表: " . json_encode($priceTable) . ", 缓存的价格表: " . json_encode($cachedPriceTable) . "3秒后会再次检查"; //@codingStandardsIgnoreLine
                        Helper::writeLog("outbound_price_table_cache", $message . json_encode($cachedPriceTable));
                        // 推送到队列延迟3秒重新检查
                        $id = $this->id;
                        dispatch(function () use ($priceTable, $id) {
                            $order = OutboundOrder::find($id);
                            if (!$order) {
                                return;
                            }
                            $cachedPriceTable = $order->getCachedPriceTable();
                            if (json_encode($cachedPriceTable) != json_encode($priceTable)) {
                                $message = "3秒后，价格表仍然不一致, id: {$id}, 计算的价格表: " . json_encode($priceTable) . ", 缓存的价格表: " . json_encode($cachedPriceTable); //@codingStandardsIgnoreLine
                                Helper::writeLog("outbound_price_table_cache", $message . json_encode($cachedPriceTable));
                                Feishu::sendNotifyText($message, Feishu::LEVEL_WARN);
                            } else {
                                Helper::writeLog("outbound_price_table_cache", "3秒后检查价格表一致, id: {$id}");
                            }
                        })->delay(now()->addSeconds(3));
                    }
                }
            }

            $priceTable = $this->getPriceTable();
            return $priceTable;
        }
    }

    public function getPriceTableEngAttribute()
    {
        /** @psalm-suppress UndefinedThisPropertyFetch */
        $priceTable = $this->price_table;
        if (!isset($priceTable['items'])) {
            return $priceTable;
        }
        $map = (array)app('user_panel')->getChargeNameToEngMap();
        $mapKeys = array_keys($map);
        foreach ($priceTable['items'] as &$item) {
            if (in_array($item['name'], $mapKeys)) {
                $item['name'] = $map[$item['name']];
            }
        }
        return $priceTable;
    }

    public function getPriceTable($chargeItems = null)
    {
        try {
            if (is_null($chargeItems)) {
                $chargeItems = $this->chargeItems();
            }
        } catch (LogicException $e) {
            return [
                'error' => $e->getMessage(),
                'code' => $e->getCode()
            ];
        } catch (\Exception $e) {
            return [
                'error' => "Can't not calculate price",
                'code' => 0
            ];
        }

        $priceTable = [
            'items' => [],
            'sum' => 0
        ];

        foreach ($chargeItems as $chargeItem) {
            $priceTable['items'][] = $chargeItem->toArray();
        }

        foreach ($priceTable['items'] as $key => $priceItem) {
            $priceTable['sum'] += $priceItem['price'] * 100;
        }

        $priceTable['sum'] = $priceTable['sum'] / 100;

        return $priceTable;
    }

    public function getAddtionPriceTableAttribute()
    {
        if (isset($this->attributes['addtion_price_table']) && $this->attributes['addtion_price_table']) {
            $table = json_decode($this->attributes['addtion_price_table'], true);
            $res = [];
            foreach ($table as $key => $item) {
                $res[$key] = array_values($item);
            }
            return $res;
        } else {
            return [];
        }
    }

    public function storeAddtionPrice($chargeName, $addtionName, $addtionPrice, $addtionRemark)
    {
        if (!in_array($chargeName, ChargeManager::supportChargeNames())) {
            throw new \Exception("不支持的保留费用{$chargeName}, 请检查");
        }

        if (!is_numeric($addtionPrice)) {
            throw new \Exception("费用{$addtionPrice}必须为数字, 请检查");
        }

        if (!isset($this->addtion_price_table)) {
            $priceTable = [];
        } else {
            $priceTable = $this->addtion_price_table;
        }

        if (!isset($priceTable[$chargeName])) {
            $priceTable[$chargeName] = [];
        }

        $priceTable[$chargeName][] = ChargeManager::initAddtionChargeItem($addtionName, $addtionPrice, $addtionRemark)->toArray();
        $this->addtion_price_table = $priceTable;
        $this->save();
    }

    public function destroyAddtionPrice($chargeName, $addtionName)
    {
        if (!in_array($chargeName, ChargeManager::supportChargeNames())) {
            throw new \Exception("不支持的保留费用{$chargeName}, 请检查"); //@codingStandardsIgnoreLine
        }

        $priceTable = $this->addtion_price_table;

        if (!isset($priceTable[$chargeName])) {
            throw new \Exception("不存在的附加费用, 无法删除"); //@codingStandardsIgnoreLine
        }

        foreach ($priceTable[$chargeName] as $key => $chargeItems) {
            if ($chargeItems["name"] == $addtionName) {
                unset($priceTable[$chargeName][$key]);
            }
        }
        $this->addtion_price_table = $priceTable;
        $this->save();
    }
}
