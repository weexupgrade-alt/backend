<?php

namespace App\Services\Business\Charge\Manager;

use App\ChargeDetail;
use App\ChargeSchedules;
use App\Exceptions\ChargeException;
use App\Exceptions\LogicException;
use App\Helper;
use App\RangeMatcher;
use App\Services\Business\Charge\AddtionChargeItem;
use App\Services\Business\Charge\ChargeItem;
use App\Services\Business\Charge\Schedule\ScheduleServer;
use App\Services\Internal\Notify\Feishu;
use App\User;
use Carbon\Carbon;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ChargeManager
{
    public $chargeable = null;
    public $callBeforeFn = null;
    public $callAfterFn = null;

    /**
     * @var ScheduleServer
     */
    protected $scheduleService = null; //当和扣费计划配合的时候，才需要
    /**
     * @var ChargeSchedules
     */
    protected $schedule = null; //当和扣费计划配合的时候，才需要

    // 默认使用全部收费项
    protected $selectNames = [];
    // 默认使用一次性收费项
    protected $chargeTerm = 'at_once';
    protected $invoices = [];
    protected $priceTable = null;
    protected $meta = [];

    public $newMessage = [];
    public $engMessage = [];

    public const CHARGE_TERM_PERIODICALLY = 'periodically';
    public const CHARGE_TERM_MUTIPLE = 'mutiple';
    public const CHARGE_TERM_AT_ONCE = 'at_once';

    private $addtionPriceTable = null;

    public static function countMoneyByDiscount($money, $discount, $precision = null)
    {
        if (!is_numeric($money)) {
            throw new \Exception('money must be numeric. |' . $money);
        }
        $finalMoney = $money;
        if (!is_null($discount) && is_numeric($discount)) {
            $finalMoney = $money * $discount;
        }
        if (!is_null($precision) && is_int($precision)) {
            $finalMoney = round($finalMoney, $precision);
        }
        return $finalMoney;
    }

    public function __construct($shippingOrder)
    {
        $this->chargeable = $shippingOrder;
    }

    /**
     * 从用户面板获取费用名称
     * @param string $name 费用名称 key（由用户面板统一管理之前的常量）
     * @return mixed
     * @throws BindingResolutionException
     * @throws ChargeException
     */
    public static function getChargeName(string $name, string $type = 'chinese_name')
    {
        // 从 user_panel 获取费用名目
        $chargeNames = (array)app('user_panel')->getChargeNames();

        $chargeName = Arr::first($chargeNames, function ($value) use ($name) {
            return $name == ($value['key'] ?? null);
        });

        if (!isset($chargeName[$type])) {
            // @codingStandardsIgnoreStart
            Helper::writeLog('charge_manager', '费用:' . $name . $type . '-未定义');
            throw new ChargeException('费用:' . $name . '-未定义');
            // @codingStandardsIgnoreEnd
        }

        return $chargeName[$type];
    }

    public function setChargeType($chargeType)
    {
        $this->selectNames = (array) $chargeType;
    }

    /**
     * @param ScheduleServer $scheduleService
     * @return $this
     */
    public function setScheduleService(ScheduleServer $scheduleService)
    {
        $this->scheduleService = $scheduleService;
        return $this;
    }

    /**
     * @return $this
     * @throws \Exception
     */
    public function bindSchedule()
    {
        if (!$this->scheduleService) {
            throw new \Exception('must set scheduleService first');
        }
        $schedule = $this->scheduleService->getSchedule();
        $this->schedule = $schedule;
        $this->newMessage = $this->schedule->supplementNewMessages();
        $this->engMessage = $this->schedule->supplementEngMessages();
        return $this;
    }

    public function isBoundSchedule()
    {
        return is_object($this->schedule);
    }

    public function setAddtionPriceTable($addtionPriceTable)
    {
        $this->addtionPriceTable = $addtionPriceTable;
    }

    public function setChargeTerm($chargeTerm)
    {
        if (!$this->isSupportTerm($chargeTerm)) {
            // @codingStandardsIgnoreLine
            throw new ChargeException(get_class($this->chargeable) . " 不支持扣费周期 " . $chargeTerm);
        }
        $this->chargeTerm = $chargeTerm;
    }

    public function meta()
    {
        return $this->meta;
    }

    public function getMetaWithKey($key)
    {
        if (isset($this->meta[$key]) && !is_null($this->meta[$key])) {
            return $this->meta[$key];
        }
        // @codingStandardsIgnoreLine
        throw new ChargeException(get_class($this) . '在Meta中没有找到key：' . $key);
    }

    public function setMeta($newArray)
    {
        if (empty($this->meta)) {
            $this->meta = [];
        }

        $this->meta = array_merge($this->meta, $newArray);

        return $this->meta;
    }

    // 计扣费校验，默认无校验，返回true
    public function validate()
    {

        ChargeManager::checkDemensions($this->chargeable);

        return true;
    }

    public static function supportChargeNames()
    {
        return [
            static::getChargeName('CHARGE_NAME_SHIPPING'),
            static::getChargeName('CHARGE_NAME_HANDLE'),
            static::getChargeName('CHARGE_NAME_PACKING'),
            static::getChargeName('CHARGE_NAME_SERVICE'),
            static::getChargeName('CHARGE_NAME_FUEL'),
            static::getChargeName('CHARGE_NAME_CHANGE_BARCODE'),
            static::getChargeName('CHARGE_NAME_LATE_PAYMENT'),
            static::getChargeName('CHARGE_NAME_CATEGORY'),
            static::getChargeName('CHARGE_NAME_STORAGE'),
            static::getChargeName('CHARGE_NAME_DISCARD'),
            static::getChargeName('CHARGE_NAME_TAKE_PHOTO'),
            static::getChargeName('CHARGE_NAME_PICKUP_SELF'),
            static::getChargeName('CHARGE_NAME_CHECK'),
            static::getChargeName('CHARGE_NAME_INBOUND_FIRST'),
            static::getChargeName('CHARGE_NAME_OUTBOUND_FIRST'),
            static::getChargeName('CHARGE_NAME_HANDLE_TIMEOUT'),
            static::getChargeName('CHARGE_NAME_UNLOADING'),
            static::getChargeName('CHARGE_NAME_LIVE_UNLOADING'),
            static::getChargeName('CHARGE_NAME_UNLOADING_BOXES'),
            static::getChargeName('CHARGE_NAME_UNLOADING_SKUS'),
        ];
    }

    public static function initAddtionChargeItem($addtionName, $addtionPrice, $addtionRemark)
    {
        if (in_array($addtionName, static::supportChargeNames())) {
            throw new LogicException(Helper::trans("charge-manager.init-addtion-charge-item.reserved-name"));
        }

        if (!$addtionName || !$addtionPrice) {
            throw new LogicException(Helper::trans("charge-manager.init-addtion-charge-item.required-fields"));
        }

        return new AddtionChargeItem($addtionName, $addtionPrice, $addtionRemark);
    }

    public function isSupportTerm($chargeTerm)
    {
        return in_array($chargeTerm, [
            static::CHARGE_TERM_PERIODICALLY,
            static::CHARGE_TERM_MUTIPLE,
            static::CHARGE_TERM_AT_ONCE,
        ]);
    }

    public function isPeriodically()
    {
        return $this->chargeTerm == static::CHARGE_TERM_PERIODICALLY;
    }

    public function isMutiple()
    {
        return $this->chargeTerm == static::CHARGE_TERM_MUTIPLE;
    }

    public function isAtOnce()
    {
        return $this->chargeTerm == static::CHARGE_TERM_AT_ONCE;
    }

    public function setCallChargeBefore($callback, $params)
    {
        if (!isset($this->chargeable) || $this->chargeable == null) {
            throw new ChargeException("Undefined chargeable object.");
        }

        $this->callBeforeFn = [
            'func' => [$this->chargeable, $callback],
            'params' => $params
        ];
    }

    public function setCallChargeAfter($callback, $params)
    {
        if (!isset($this->chargeable) || $this->chargeable == null) {
            throw new ChargeException("Undefined chargeable object.");
        }

        $this->callAfterFn = [
            'func' => [$this->chargeable, $callback],
            'params' => $params
        ];
    }

    /**
     * @throws \Throwable
     */
    final public function doChargeBefore()
    {
        if ($this->isBoundSchedule()) {
            $this->scheduleService->doChargeBefore();
        }
        $this->subDoChargeBefore();
    }

    protected function subDoChargeBefore()
    {
        // 子类中实现
    }

    public function doChargeSuccess()
    {
        // 子类中实现
    }

    /**
     * 是否允许计费为零
     */
    public function isZeroPermitted()
    {
        return false;
    }

    /**
     * 当计费金额为 0 或负数的时候发通知
     */
    public function notifyForZeroOrNegativePrice(float $totalPrice): ?array
    {
        try {
            // 计费正常（正数）或仓储费为零且允许跳过的情况
            if ($totalPrice > 0 || ($this->isBoundSchedule() && $totalPrice == 0)) {
                return null;
            }

            // @codingStandardsIgnoreStart
            $className = class_basename($this);
            $chargeable = $this->chargeable;
            $chargeableName = class_basename($chargeable);
            $chargeableId = $chargeable->id ?? '未知';
            $currency = $chargeable->currency ?? '未知';
            $isZeroPermitted = $this->isZeroPermitted();

            $level = ($totalPrice == 0 && $isZeroPermitted)
                ? Feishu::LEVEL_INFO
                : Feishu::LEVEL_CRITICAL;

            $message = sprintf(
                "【计费金额监控】<br>计费类：%s<br>订单类：%s<br>订单ID：%s<br>总金额：%s %s<br>允许零：%s",
                $className,
                $chargeableName,
                $chargeableId,
                $totalPrice,
                $currency,
                $isZeroPermitted ? '是' : '否'
            );

            Helper::writeLog("charge_price_error", $message);
            Feishu::sendNotifyText($message, $level, [Feishu::TAG_CHARGE]);

            return compact('level', 'message', 'isZeroPermitted');
        } catch (\Throwable $e) {
            $errorMessage = sprintf("计费金额监控出错：%s", $e->getMessage());
            Feishu::sendNotifyText($errorMessage, Feishu::LEVEL_ERROR, [Feishu::TAG_CHARGE]);
            // @codingStandardsIgnoreEnd
            return null;
        }
    }

    /**
     * 执行完整的计扣费操作
     * @param null $chargeType
     * @throws \Throwable
     */
    public function doCharge($chargeType = null, $force = false)
    {
        $chargeType = $chargeType ?: static::CHARGE_TERM_AT_ONCE;

        //如果是根据计划执行的扣费，那么先验证下该计划
        if ($this->isBoundSchedule()) {
            $this->scheduleService->validForDoCharge();
        }
        // 计扣费前必然执行
        if ($this->callBeforeFn != null) {
            call_user_func($this->callBeforeFn['func'], $this->callBeforeFn['params']);
        }

        $this->validate();

        DB::transaction(function () use ($chargeType, $force) {
            // 设置计费类型
            $this->setChargeTerm($chargeType);

            // 部分需要用到的数据(如:meta)在计费过程中才产生，先计一次费
            $totalPrice = $this->totalPrice();
            $this->notifyForZeroOrNegativePrice($totalPrice);

            if ($totalPrice == 0) {
                if ($this->isBoundSchedule()) { //如果是根据计划执行的扣费，那么要设置计划为已扣费
                    $this->scheduleService->setScheduleCharged();
                }
                return;
            }

            // 保存ChargeDetail
            $this->syncChargeDetails();

            // 扣费前
            $this->doChargeBefore();

            // 尝试扣费
            $this->executeChargeSelected($force);

            // 扣费成功副作用
            $this->doChargeSuccess();
        });

        // 计扣费后必然执行
        if ($this->callAfterFn != null) {
            call_user_func($this->callAfterFn['func'], $this->callAfterFn['params']);
        }
    }

    public function getChargeOwner()
    {
        if (!isset($this->chargeable->user_id)) {
            // @codingStandardsIgnoreLine
            throw new ChargeException(get_class($this->chargeable) . " 没有找到user_id属性");
        }

        $chargeOwner = User::where('id', $this->chargeable->user_id)->first();
        return $chargeOwner;
    }

    // 如果有附加费用，合并附加费用
    public function mergeAddtionPriceTable($chargeItems)
    {
        if (!isset($this->chargeable->addtion_price_table) || !is_array($this->chargeable->addtion_price_table)) {
            return $chargeItems;
        }

        foreach ($this->chargeable->addtion_price_table as $chargeName => $addtionChargeItems) {
            foreach ($chargeItems as $key => $item) {
                if ($item->name() == $chargeName) {
                    $chargeItems[$key]->setAddtion($addtionChargeItems);
                }
            }
        }

        return $chargeItems;
    }

    // 同步计费结果到 ChargeDetail
    public function syncChargeDetails()
    {
        $chargeItems = $this->chargeItemsSelected();

        if (!method_exists($this->chargeable, 'chargeDetails')) {
            // @codingStandardsIgnoreLine
            throw new ChargeException(get_class($this->chargeable) . " 没有找到chargeDetails方法");
        }

        $userId = $this->getChargeOwner()->id;
        $this->invoices = [];

        foreach ($chargeItems as $chargeItem) {
            $chargeDetail = ChargeDetail::transformByChargeItem($chargeItem, $userId);
            if (!$this->chargeable->currency) {  /** @phpstan-ignore-line */
                // @codingStandardsIgnoreLine
                throw new ChargeException(get_class($this->chargeable) . " id:" . $this->chargeable->id . "，currency属性为空"); /** @phpstan-ignore-line */
            }
            $chargeDetail['currency'] = $this->chargeable->currency; /** @phpstan-ignore-line */
            if ($this->isBoundSchedule()) {
                $chargeDetail['charge_schedules_id'] = $this->schedule->id;
            }

            if ($this->isAtOnce()) {
                $this->invoices[] = $this->chargeable->chargeDetails()->updateOrCreate([
                    'name' => $chargeItem->name(),
                    'user_id' => $userId,
                ], $chargeDetail);
            } else {
                $this->invoices[] = $this->chargeable->chargeDetails()->create($chargeDetail);
            }
        }
    }

    public function getMode()
    {
        if ($this->isPeriodically()) {
            return 'cycle';
        } elseif ($this->isMutiple()) {
            return 'muti';
        } else {
            return 'once';
        }
    }

    public function executeChargeSelected($force = false)
    {
        if ($this->isPeriodically()) {
            // 周期收费项数组，异步、多次执行扣费, 此项扣费下面全都是强制扣费，不用传入参数force
            return $this->executeChargePeriodically();
        } elseif ($this->isMutiple()) {
            // 多性收费项数组，同步、多次执行扣费
            return $this->executeChargeMutiple($force);
        } else {
            // 一次性收费项数组，同步、单次执行扣费
            return $this->executeChargeAtOnce($force);
        }
    }

    public function executeChargePeriodically()
    {
        return false;
    }

    public function executeChargeMutiple($force = false)
    {
        return false;
    }

    public function executeChargeAtOnce($force = false)
    {
        return false;
    }

    public function executeAtomicCharge($totalPrice, $message, $orderId = null, $tracking = null, $meta = null, $force = false)
    {
        if (empty($this->invoices)) {
            throw new ChargeException("Empty chargeDetails error.");
        }

        $owner = $this->getChargeOwner();
        $currency = $this->chargeable->currency;
//        if ($this->meta()['warehouse_id'] && $this->meta()['warehouse_id'] > 0) {
//            /** @var Warehouse $warehouse */
//            $warehouse = Warehouse::query()->findOrFail($this->meta()['warehouse_id']);
//            $currency = $warehouse->currency;
//        }

        return $owner->deduceBalance($this->meta()['warehouse_id'], $this->getMode(), $this->invoices, $totalPrice, $message, $currency, $orderId, $tracking, $meta, $force);
    }

    public function createUserBillSelected()
    {
        if ($this->isPeriodically()) {
            // 周期收费项数组，异步、多次执行创建账单
            return $this->createUserBillPeriodically();
        } elseif ($this->isMutiple()) {
            // 多性收费项数组，同步、多次执行创建账单
            return $this->createUserBillMutiple();
        } else {
            // 一次性收费项数组，同步、单次执行创建账单
            return $this->createUserBillAtOnce();
        }
    }

    public function createUserBillPeriodically()
    {
        return false;
    }

    public function createUserBillMutiple()
    {
        return false;
    }

    public function createUserBillAtOnce()
    {
        return false;
    }

    public function chargeItemsSelected()
    {
        if ($this->isBoundSchedule()) {
            return $this->schedule->chargeItems();
        }

        if ($this->isPeriodically()) {
            // 周期收费项数组，异步、多次执行计费
            $chargeItems = $this->chargeItemsPeriodically();
        } elseif ($this->isMutiple()) {
            // 多性收费项数组，同步、多次执行计费
            $chargeItems = $this->chargeItemsMutiple();
        } else {
            // 一次性收费项数组，同步、单次执行计费
            $chargeItems = $this->chargeItemsAtOnce();
        }

        $chargeItems = $this->mergeAddtionPriceTable($chargeItems);

        if (!$this->selectNames) {
            return $chargeItems;
        }

        $res = [];

        foreach ($chargeItems as $chargeItem) {
            if (in_array($chargeItem->name(), $this->selectNames)) {
                $res[] = $chargeItem;
            }
        }

        return $res;
    }

    public function chargeItemsPeriodically()
    {
        return [];
    }

    public function chargeItemsMutiple()
    {
        return [];
    }

    public function chargeItemsAtOnce()
    {
        return [];
    }

    public function priceTable()
    {
        if ($this->isBoundSchedule()) {
            return $this->schedule->priceTable();
        }

        $chargeItems = $this->chargeItemsSelected();

        $this->priceTable = [
            'items' => [],
            'sum' => 0
        ];

        foreach ($chargeItems as $chargeItem) {
            $this->priceTable['items'][] = $chargeItem->toArray();
        }

        foreach ($this->priceTable['items'] as $key => $priceItem) {
            $this->priceTable['sum'] += $priceItem['price'] * 100;
        }

        $this->priceTable['sum'] = $this->priceTable['sum'] / 100;

        return $this->priceTable;
    }

    public function totalPrice()
    {
        $priceTable = $this->priceTable();
        return $priceTable['sum'];
    }

    public function print($echo = true)
    {
        $arrayAtOnce = [];
        $arrayPeriodically = [];
        $arrayMutiple = [];

        $priceTable = $this->mergeAddtionPriceTable($this->chargeItemsAtOnce());
        foreach ($priceTable as $item) {
            $arrayAtOnce[] = $item->toArray();
        }

        $priceTable = $this->mergeAddtionPriceTable($this->chargeItemsPeriodically());
        foreach ($priceTable as $item) {
            $arrayPeriodically[] = $item->toArray();
        }

        $priceTable = $this->mergeAddtionPriceTable($this->chargeItemsMutiple());
        foreach ($priceTable as $item) {
            $arrayMutiple[] = $item->toArray();
        }

        // @codingStandardsIgnoreStart
        if ($echo) {
            echo '单次扣费:' . json_encode($arrayAtOnce, JSON_UNESCAPED_UNICODE) . PHP_EOL;
            echo '周期扣费:' . json_encode($arrayPeriodically, JSON_UNESCAPED_UNICODE) . PHP_EOL;
            echo '多次扣费:' . json_encode($arrayMutiple, JSON_UNESCAPED_UNICODE) . PHP_EOL;
            echo '扣费Meta:' . json_encode($this->meta(), JSON_UNESCAPED_UNICODE) . PHP_EOL;
        } else {
            Log::info('单次扣费:' . json_encode($arrayAtOnce));
            Log::info('周期扣费:' . json_encode($arrayPeriodically));
            Log::info('多次扣费:' . json_encode($arrayMutiple));
        }
        // @codingStandardsIgnoreEnd
    }

    // 运费
    public function getShippingCharge()
    {
        return null;
    }

    public function getShippingAdditionalCharge()
    {
        return null;
    }

    // 处理费
    public function getHandleCharge()
    {
        return null;
    }

    // 签收费
    public function getSigconCharge()
    {
        return null;
    }

    // 包材费
    public function getPackingCharge()
    {
        return null;
    }

    // 服务费
    public function getServiceCharge()
    {
        return null;
    }

    // 燃油费
    public function getFuelCharge()
    {
        return null;
    }

    // 换标费
    public function getChangeBarcodeCharge()
    {
        return null;
    }

    // 自提费
    public function getPickUpSelfCharge()
    {
        return null;
    }

    // 品类费
    public function getCategoryCharge()
    {
        return null;
    }

    // 仓储费
    public function getStorageCharge()
    {
        return null;
    }

    // 清点费
    public function getCheckCharge()
    {
        return null;
    }

    // 弃置费
    public function getDiscardCharge()
    {
        return null;
    }

    // 拍照费
    public function getTakePhotoCharge()
    {
        return null;
    }

    // 优先入库费
    public function getInboundFirstCharge()
    {
        return null;
    }

    // 优先出库费
    public function getOutboundFirstCharge()
    {
        return null;
    }

    // 延迟处理费
    public function getHandleTimeoutCharge()
    {
        return null;
    }

    // 卸柜费
    public function getUnloadingCharge()
    {
        return null;
    }

    // 当场卸柜费
    public function getLiveUnloadingCharge()
    {
        return null;
    }

    // 卸柜箱数附加费
    public function getUnloadingBoxes()
    {
        return null;
    }

    // 卸柜SKU附加费
    public function getUnloadingSkus()
    {
        return null;
    }

    // 超渠道附加费
    public function getOverChannelCharge()
    {
        return null;
    }

    //异形附加费
    public function getAbnormityCharge()
    {
        return null;
    }

    // 危险品附加费
    public function getDangerCharge()
    {
        return null;
    }

    /**
     * 判断当前是否应收住宅地址附加费，是否处于旺季附加费时间段内
     * 现在系统暂时未收取住宅地址附加费，时间延续上次收费的时间段
     */
    public function isResidentialExtraTime()
    {
        // 拿取渠道配置的住宅地址附加费时间段
        $channel = $this->chargeable->getShippingChannel();
        if (is_null($channel)) {
            throw new LogicException(Helper::trans("charge-manager.is-residential-extra-time.channel-not-found"));
        }

        $channelResidentialExtraTime = $channel->getResidentialExtraTime();
        if (
            isset($channelResidentialExtraTime) &&
            is_array($channelResidentialExtraTime) &&
            count($channelResidentialExtraTime) > 0
        ) {
            // @codingStandardsIgnoreLine
            $start = Helper::generateFutureTiming($channelResidentialExtraTime['start_at'], "{$channel->key}: 住宅地址附加费");
            $end = Carbon::parse($channelResidentialExtraTime['end_at']);

            /**
             * 开始时间 进行 startOfDay() 转化，拿取到当天的第一毫秒，防止毫秒级判断出问题
             * 结束时间 进行 endOfDay() 转化，拿取到当天的第后一毫秒，防止毫秒级判断出问题
             */
            if (!Carbon::now()->isBetween($start->startOfDay(), $end->endOfDay())) {
                return false;
            }
            return true;
        }
        return false;
    }

    /**
     * 判断当前是否应收旺季附加费，
     * 暂定是在 1月1日到12月31日
     */
    public function isBusySeason()
    {
        // 此处的时间应该 精确到秒，不然会出现 12-31 不在判断范围内
        $start = Carbon::create(date('Y'), 1, 1, 0, 0, 0);
        $end = Carbon::create(date('Y'), 12, 31, 23, 59, 59);
        // 从配置文件获取旺季开始时间和结束时间
        $channel = $this->chargeable->getShippingChannel();
        if (!is_null($channel)) {
            $channelBusySeason = $channel->getBusySeasonTimeSlot();
            if (!is_null($channelBusySeason)) {
                // @codingStandardsIgnoreLine
                $start = Helper::generateFutureTiming($channelBusySeason['start_at'], "{$channel->key}: 旺季附加费");
                $end = Carbon::parse($channelBusySeason['end_at']);
            }
        }

        /**
         * 开始时间 进行 startOfDay() 转化，拿取到当天的第一毫秒，防止毫秒级判断出问题
         * 结束时间 进行 endOfDay() 转化，拿取到当天的第后一毫秒，防止毫秒级判断出问题
         */
        if (!Carbon::now()->isBetween($start->startOfDay(), $end->endOfDay())) {
            return false;
        }
        return true;
    }

    /**
     * 获取旺季附加费超大超重价格
     */
    public function getBusySeasonOverPrice($channelPrice, $type)
    {
        if (isset($channelPrice['stages']) && count($channelPrice['stages']) > 0) {
            foreach ($channelPrice['stages'] as $stage) {
                if (!isset($stage['>=']) || !isset($stage['<']) || !isset($stage[$type])) {
                    continue;
                }

                $startedAt = Carbon::parse($stage['>=']);
                $endedAt = Carbon::parse($stage['<']);
                if (Carbon::now()->isBetween($startedAt, $endedAt)) {
                    return $stage[$type];
                }
            }
        }

        if (!isset($channelPrice[$type])) {
            return 0;
        }

        return $channelPrice[$type];
    }

    /**
     * 获取旺季附加费按重量计费
     */
    public function getBusySeasonWeightStage($channelPrice, $shippingZone, $shippingWeight)
    {
        $charge = 0;
        $foreachWeightRange = function ($weightRange) use ($shippingWeight) {
            foreach ($weightRange as $rangeKey => $rangeVal) {
                $matcher = new RangeMatcher($rangeKey);
                if ($matcher->matching($shippingWeight)) {
                    return $rangeVal;
                }
            }
            // @codingStandardsIgnoreLine
            throw new ChargeException("旺季附加费计费重量超出范围");
        };
        if (isset($channelPrice['stages']) && count($channelPrice['stages']) > 0) {
            foreach ($channelPrice['stages'] as $keyRange => $stageVal) {
                $rangeMatcher = new RangeMatcher($keyRange);
                if ($rangeMatcher->matching($shippingZone)) {
                    $charge = $foreachWeightRange($stageVal);
                    break;
                }
            }
        }
        return $charge;
    }

    // 旺季附加费
    public function getBusySeasonCharge()
    {
        return null;
    }

    // 拒收/召回费
    public function getRefuseBackCharge()
    {
        return null;
    }

    // 无法派送退回费
    public function getReturnBackCharge()
    {
        return null;
    }

    // 地址校验更改费
    public function getAddressChangeCharge()
    {
        return null;
    }


    /**
     * 递归检查chargeable对象是否存在长宽高属性，以及长宽高是否对应最长边，次长边，最短边
     */
    public static function checkDemensions($obj)
    {

        $className = get_class($obj);
        $id = isset($obj->id) ? $obj->id : '';

        if (
            isset($obj->length)
            && isset($obj->width)
            && isset($obj->height)
        ) {
            if (
                !Helper::isDimensionsCorrect(
                    $obj->length,
                    $obj->width,
                    $obj->height
                )
            ) {
                // @codingStandardsIgnoreLine
                throw new ChargeException("类名:{$className},ID:{$id},计费失败，长：{$obj->length}，宽：{$obj->width}，高：{$obj->height}，未对应最长边，次长边，最短边");
            }
        }
    }

    /**
     * 递归检查传递给用户面板的 mate，有几个特别属性需要进行toString的处理，不然精度会丢失
     * 暂时使用到此函数处理的 扣费任务有：
     *
     *      大宗商品批次储位扣费 app/Services/Charge/Manager/BulkPutCommodityBatchManager.php
     *          'commodity_id', 'item_id', 'batch_id' 字段精度丢失
     *      小包储位费，app/Services/Charge/Manager/CommodityStorageManager.php
     *          'storage_id' 字段精度丢失
     * @param $input
     * @return mixed
     */
    public function convertSpecificKeysToStrings($input)
    {
        $specialKey = ['commodity_id', 'item_id', 'batch_id', 'storage_id'];
        if (is_array($input)) {
            foreach ($input as $key => &$value) {
                // 如果扫描到的key 属于需要处理的int类型，那么转化为 string类型，以免精度丢失
                if (in_array($key, $specialKey)) {
                    if (is_array($value)) {
                        // 如果是数组继续递归处理
                        $value = $this->convertSpecificKeysToStrings($value);
                    } elseif (is_int($value)) {
                        // 转化为string
                        $value = strval($value);
                    }
                } else {
                    // 继续递归处理
                    $value = $this->convertSpecificKeysToStrings($value);
                }
            }
            unset($value); // 避免潜在的引用问题
        }
        return $input;
    }

    /**
     * 读取ChargeManager配置
     * @param string $key
     * @return \Illuminate\Config\Repository|\Illuminate\Contracts\Foundation\Application|mixed
     */
    protected function getChargeManagerConfigs(string $key)
    {
        return config('charge_manager.' . $key);
    }

    /**
     *  获取配置文件中的 旺季时间配置
     * @return \Illuminate\Config\Repository|\Illuminate\Contracts\Foundation\Application|mixed
     */
    protected function getChargeManagerBusyTimeConfig()
    {
        // 检查开始时间，符合条件时进行通知
        $busyTime = $this->getChargeManagerConfigs('busyTime');
        /** @psalm-suppress InvalidArgument */
        $startBusyTime = $busyTime[0] ?? null;
        if ($startBusyTime) {
            // @codingStandardsIgnoreLine
            Helper::generateFutureTiming($startBusyTime, '旺季仓储费');
        }

        return $this->getChargeManagerConfigs('busyTime');
    }

    /**
     * 从并行计算获取价格表
     * (后期可删除)
     */
    public function chargeItemsAtOnceParallel()
    {
        return [];
    }
    /**
     * 从并行计算获取价格表
     * (后期可删除)
     */
    public function chargeItemsPeriodicallyParallel()
    {
        return [];
    }
    /**
     * 从并行计算获取价格表
     * (后期可删除)
     */
    public function chargeItemsMutipleParallel()
    {
        return [];
    }
    /**
     * 用于比较主服务和用户面板计算的两个价格表，判断是否有差异，并将结果推送飞书
     * (后期可删除)
     * @param float $originTotalPrice
     * @return string 错误信息
     */
    public function comparePriceTables($originTotalPrice = 0)
    {
        $chargeableClass = get_class($this->chargeable);
        $managerClass = get_class($this);
        $origin = [];
        $originArr = [];
        $parallel = [];
        $parallelArr = [];
        $parallelSum = 0;
        $originSum = round($originTotalPrice, 2);
        $threshold = 0;
        $message = "【{$managerClass}】「{$chargeableClass}」{$this->chargeable->id}" . PHP_EOL;

        // @codingStandardsIgnoreStart
        try {
            if ($this->isAtOnce()) {
                $parallel = $this->chargeItemsAtOnceParallel();
            }
            if ($this->isMutiple()) {
                $parallel = $this->chargeItemsMutipleParallel();
            }
            if ($this->isPeriodically()) {
                $parallel = $this->chargeItemsPeriodicallyParallel();
                $threshold = 0.03; // 仓储计费体积计算有差异，最大误差在0.03 忽略这部分
            }
            $mapFunc = function ($item) {
                if ($item instanceof ChargeItem) {
                    return $item->toArray(); // 将ChargeItem转换为数组，后续才可以JSON序列化
                }
                return [];
            };
            $parallelArr = array_values(array_map($mapFunc, $parallel));
            $parallelSum = round(array_sum(data_get($parallelArr, '*.price', 0)), 2);

            if ($originSum != $parallelSum) { // 若原始价格与并行计算的对不上，则重新获取一遍原始计算价格
                Helper::writeLog('compare_charge', $message."第一次比较有误:原始计算总价:{$originSum},并行计算总价:{$parallelSum}");
                if ($this->isAtOnce()) {
                    $origin = $this->chargeItemsAtOnce();
                }
                if ($this->isMutiple()) {
                    $origin = $this->chargeItemsMutiple();
                }
                if ($this->isPeriodically()) {
                    // 仓储费由于时间限制，无法重新获取
                    $originArr = ['originPrice' => $originTotalPrice];
                } else {
                    $originArr = array_values(array_map($mapFunc, $origin));
                    $originSum = round(array_sum(data_get($originArr, '*.price', 0)), 2);
                }
            }
        } catch (\Throwable $th) {
            $message .= "比较计算的价格表异常：" . PHP_EOL;
            $message .=  $th->getMessage();
            Feishu::sendNotifyText($message, Feishu::LEVEL_ERROR, [Feishu::TAG_CHARGE]);
            $message .= PHP_EOL . $th->getTraceAsString();
            Helper::writeLog('compare_charge', $message);
            return $message;
        }

        $message .= "原始计算总价:{$originSum},并行计算总价:{$parallelSum}";
        if ($originSum != $parallelSum) {
            $message .= PHP_EOL . "主服务与用户面板计算价格表有误：" . PHP_EOL;
            $message .= '```JSON' . PHP_EOL;
            $message .= '// 当前计算价格表：' . PHP_EOL ;
            $message .= json_encode($originArr, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
            $message .= '// 并行计算价格表：'  . PHP_EOL;
            $message .= json_encode($parallelArr, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
            $message .= '```' . PHP_EOL;
            if (abs((float)bcsub((string)$originSum, (string)$parallelSum, 2)) > $threshold) {
                Feishu::sendNotifyText($message, Feishu::LEVEL_WARN, [Feishu::TAG_CHARGE]);
            }
        }
        Helper::writeLog('compare_charge', $message);
        // @codingStandardsIgnoreEnd
        return $message;
    }
}
