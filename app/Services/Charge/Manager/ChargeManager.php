<?php

namespace App\Services\Charge\Manager;

use App\Exceptions\LogicException;
use App\ChargeSchedules;
use App\Services\Charge\Schedule\ScheduleServer;
use App\User;
use App\ShippingOrder;
use App\ChargeDetail;
use App\Helper;
use App\Services\Charge\AddtionChargeItem;
use App\Exceptions\ChargeException;
use Carbon\Carbon;
<<<<<<< HEAD
<<<<<<< HEAD


=======
use Illuminate\Support\Facades\Redis;
use malkusch\lock\mutex\PredisMutex;
>>>>>>> master
=======


>>>>>>> 232ec8a5 (enhance/计费是校验尺寸-#1002)
>>>>>>> f780328b378c47e59695d2ca5797d4a988b227c1

class ChargeManager
{
    public $chargeable = null;
    public $callBeforeFn = null;
    public $callAfterFn = null;

    /**
     * 旺季附加费 收费标准
     */
    public static $busySeasonPrice = [
        'large' => 47, //旺季附加费，超大收取47美金
        'long_weight' => 4.1  //旺季附加费，超长 或 超重收取4.1美金
    ];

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

    const CHARGE_TERM_PERIODICALLY = 'periodically';
    const CHARGE_TERM_MUTIPLE = 'mutiple';
    const CHARGE_TERM_AT_ONCE = 'at_once';

    const CHARGE_NAME_SHIPPING = '运费';
    const CHARGE_NAME_SHIPPING_ADDITIONAL = '运费附加费';
    const CHARGE_NAME_SIGCON = '签收费';
    const CHARGE_NAME_HANDLE = '处理费';
    const CHARGE_NAME_PACKING = '包材费';
    const CHARGE_NAME_SERVICE = '服务费';
    const CHARGE_NAME_FUEL = '燃油费';
    const CHARGE_NAME_CHANGE_BARCODE = '换标费';
    const CHARGE_NAME_LATE_PAYMENT = '滞纳金';
    const CHARGE_NAME_CATEGORY = '品类费';
    const CHARGE_NAME_STORAGE = '仓储费';
    const CHARGE_NAME_STORAGE_BUSY_SEASON_ADDITIONAL = '仓储旺季附加费';
    const CHARGE_NAME_DISCARD = '弃置费';
    const CHARGE_NAME_TAKE_PHOTO = '拍照费';
    const CHARGE_NAME_PICKUP_SELF = '自提费';
    const CHARGE_NAME_CHECK = '清点费';
    const CHARGE_NAME_INBOUND_FIRST = '优先入库费';
    const CHARGE_NAME_OUTBOUND_FIRST = '优先出库费';
    const CHARGE_NAME_HANDLE_TIMEOUT = '延迟处理费';

    const CHARGE_NAME_UNLOADING = '卸柜费';
    const CHARGE_NAME_LIVE_UNLOADING = '当场卸柜费';
    const CHARGE_NAME_UNLOADING_BOXES = '卸柜箱数附加费';
    const CHARGE_NAME_UNLOADING_SKUS = '卸柜SKU附加费';
    const CHARGE_NAME_RESIDENCE = '住宅地址附加费';
    const CHARGE_NAME_OVER_LONG = '超长附加费';
    const CHARGE_NAME_OVER_WEIGHT = '超重附加费';
    const CHARGE_NAME_OVER_LARGE = '超大件附加费';
    const CHARGE_NAME_ADDRESS_REMOTE = '偏远地址附加费';
    const CHARGE_NAME_OVER_CHANNEL = '超渠道附加费';
    const CHARGE_NAME_ABNORMITY = '异形附加费';
    const CHARGE_NAME_DANGER = '危险品附加费';
    const CHARGE_NAME_BUSY_SEASON = '旺季附加费';
    const CHARGE_NAME_REFUSE_BACK = '拒收/召回费';
    const CHARGE_NAME_RETURN_BACK = '无法派送退回费';
    const CHARGE_NAME_ADDRESS_CHARGE = '无法派送退回费';

    public static function countMoneyByDiscount($money, $discount, $precision = null)
    {
        if (!is_numeric($money)) throw new \Exception('money must be numeric. |' . $money);
        $finalMoney = $money;
        if (!is_null($discount) && is_numeric($discount)) {
            $finalMoney = $money * $discount;
        }
        if (!is_null($precision) && is_int($precision)) {
            $finalMoney = round($finalMoney, $precision);
        }
        return $finalMoney;
    }

    public function __construct(ShippingOrder $shippingOrder)
    {
        $this->chargeable = $shippingOrder;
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
            throw new ChargeException(get_class($this->chargeable) . " 不支持扣费周期 " . $chargeTerm);
        }
        $this->chargeTerm = $chargeTerm;
    }

    public function meta()
    {
        return $this->meta;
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
        $data = json_decode(json_encode($this->chargeable));
        ChargeManager::checkDemensions($data);

        return true;
    }

    public static function supportChargeNames()
    {
        return [
            static::CHARGE_NAME_SHIPPING,
            static::CHARGE_NAME_HANDLE,
            static::CHARGE_NAME_PACKING,
            static::CHARGE_NAME_SERVICE,
            static::CHARGE_NAME_FUEL,
            static::CHARGE_NAME_CHANGE_BARCODE,
            static::CHARGE_NAME_LATE_PAYMENT,
            static::CHARGE_NAME_CATEGORY,
            static::CHARGE_NAME_STORAGE,
            static::CHARGE_NAME_DISCARD,
            static::CHARGE_NAME_TAKE_PHOTO,
            static::CHARGE_NAME_PICKUP_SELF,
            static::CHARGE_NAME_CHECK,
            static::CHARGE_NAME_INBOUND_FIRST,
            static::CHARGE_NAME_OUTBOUND_FIRST,
            static::CHARGE_NAME_HANDLE_TIMEOUT,
            static::CHARGE_NAME_UNLOADING,
            static::CHARGE_NAME_LIVE_UNLOADING,
            static::CHARGE_NAME_UNLOADING_BOXES,
            static::CHARGE_NAME_UNLOADING_SKUS,
        ];
    }

    public static function initAddtionChargeItem($addtionName, $addtionPrice, $addtionRemark)
    {
        if (in_array($addtionName, static::supportChargeNames())) {
            throw new LogicException("保留费用名不能作为附加费用名, 请检查并修改");
        }

        if (!$addtionName || !$addtionPrice) {
            throw new LogicException("附加费用名称和金额必须填写, 请检查并修改");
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
        $this->_doChargeBefore();
    }

    protected function _doChargeBefore()
    {
    }

    public function doChargeSuccess()
    {
    }

    /**
     * 执行完整的计扣费操作
     * @param null $chargeType
     * @throws \Throwable
     */
    public function doCharge($chargeType = null)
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

        \DB::transaction(function () use ($chargeType) {
            // 设置计费类型
            $this->setChargeTerm($chargeType);

            // 部分需要用到的数据(如:meta)在计费过程中才产生，先计一次费
            $totalPrice = $this->totalPrice();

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
            $this->executeChargeSelected();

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
            throw new ChargeException(get_class($this->chargeable) . " 没有找到chargeDetails方法");
        }

        $userId = $this->getChargeOwner()->id;
        $this->invoices = [];

        foreach ($chargeItems as $chargeItem) {
            $chargeDetail = ChargeDetail::transformByChargeItem($chargeItem, $userId);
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

    public function executeChargeSelected()
    {
        if ($this->isPeriodically()) {
            // 周期收费项数组，异步、多次执行扣费
            return $this->executeChargePeriodically();
        } elseif ($this->isMutiple()) {
            // 多性收费项数组，同步、多次执行扣费
            return $this->executeChargeMutiple();
        } else {
            // 一次性收费项数组，同步、单次执行扣费
            return $this->executeChargeAtOnce();
        }
    }

    public function executeChargePeriodically()
    {
        return false;
    }

    public function executeChargeMutiple()
    {
        return false;
    }

    public function executeChargeAtOnce()
    {
        return false;
    }

    public function executeAtomicCharge($totalPrice, $message, $orderId = null, $tracking = null, $meta = null, $force = false)
    {
        if (empty($this->invoices)) {
            throw new ChargeException("Empty chargeDetails error.");
        }

        $owner = $this->getChargeOwner();
        return $owner->deduceBalance($this->meta()['warehouse_id'], $this->getMode(), $this->invoices, $totalPrice, $message, $orderId, $tracking, $meta, $force);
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

        if ($echo) {
            echo '单次扣费:' . json_encode($arrayAtOnce, JSON_UNESCAPED_UNICODE) . PHP_EOL;
            echo '周期扣费:' . json_encode($arrayPeriodically, JSON_UNESCAPED_UNICODE) . PHP_EOL;
            echo '多次扣费:' . json_encode($arrayMutiple, JSON_UNESCAPED_UNICODE) . PHP_EOL;
            echo '扣费Meta:' . json_encode($this->meta(), JSON_UNESCAPED_UNICODE) . PHP_EOL;
        } else {
            \Log::info('单次扣费:' . json_encode($arrayAtOnce));
            \Log::info('周期扣费:' . json_encode($arrayPeriodically));
            \Log::info('多次扣费:' . json_encode($arrayMutiple));
        }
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
    public function getOverChannelCharge(){
        return null;
    }

    //异形附加费
    public function getAbnormityCharge(){
        return null;
    }

    // 危险品附加费
    public function getDangerCharge(){
        return null;
    }


    /**
     * 判断当前是否应收旺季附加费，
     * 暂定是在 1月1日到12月31日
     */
    public function isBusySeason(){
        $start = Carbon::create(date('Y'), 1, 1);
        $end = Carbon::create(date('Y'), 12, 31);
        if (!Carbon::now()->isBetween($start, $end)) {
            return false;
        }
        return true;
    }

    // 旺季附加费
    public function getBusySeasonCharge(){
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

<<<<<<< HEAD

    /**
     * 递归检查chargeable对象是否存在长宽高属性，以及长宽高是否对应最长边，次长边，最短边
     */
    public static function checkDemensions($obj)
    {
        
        
        if (
            isset($obj->length)
            && isset($obj->width)
            && isset($obj->height)
        ) {
            if (!Helper::isDimensionsCorrect(
                $obj->length,
                $obj->width,
                $obj->height
            )) {
                throw new ChargeException("计费失败，长：{$obj->length}，宽：{$obj->width}，高：{$obj->height}，未对应最长边，次长边，最短边");
            }
        }

        foreach($obj as $k => $v){
            if (is_object($v)) { 
                ChargeManager::checkDemensions($v);
            }
            if(is_array($v)){
                foreach($v as $_k => $_v){
                    if (is_object($_v)) { 
                        ChargeManager::checkDemensions($_v);
                    }
                }
            }
        }
    }
=======
>>>>>>> master
}
