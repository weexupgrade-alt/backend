<?php

namespace App\Services\Charge\Schedule;

use App\Exceptions\ChargeSchedules\ScheduleExistsException;
use App\Exceptions\ChargeSchedules\ScheduleNotExistsException;
use App\Helper;
use App\ChargeSchedules;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\Charge\Manager\CommodityStorageManager;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;

abstract class ScheduleServer
{
    public const TYPE_COMMODITY_STORAGE = 'commodity_storage';
    public const TYPE_RETURN_BULK_STORAGE_HISTORY = 'return_bulk_storage_history';
    public const TYPE_BULK_TRANSPORT_STORAGE_HISTORY = 'bulk_transport_storage_history';
    //CONST TYPE_BULK_STORAGE_BOX_ITEM = 'bulk_storage_box_item';
    public const TYPE_BULK_PUT_COMMODITY_BATCH = 'bulk_put_commodity_batch';

    //CONST SCHEDULE_TYPE_DAILY = 'daily';

    protected static $typesMap = [
        self::TYPE_COMMODITY_STORAGE => ScheduleCommodityStorage::class,
        self::TYPE_RETURN_BULK_STORAGE_HISTORY => ScheduleReturnBulkStorageHistory::class,
        self::TYPE_BULK_TRANSPORT_STORAGE_HISTORY => ScheduleBulkTransportStorageHistory::class,
        //self::TYPE_BULK_STORAGE_BOX_ITEM => ScheduleBulkStorageBoxItem::class,
        self::TYPE_BULK_PUT_COMMODITY_BATCH => ScheduleBulkPutCommodityBatch::class,
    ];

    public static $type = null;

    public const PAID_AT_STATIC_TIME = '17:00:00';  //写死给paid at的时间，写死是因为会影响到下一个扣费日的时间点。

    public static $separateTimePoint = '17:00';  //控制计划当日实际开始运行的时间点。注意时区，现在项目DB里都是北京时间，那这里只能先按北京时区配置

    public static $chargeMangerTerm = null;

    public static $chargeManagerClass = null;

    public static $chargeableClass = null;

    protected $typeId = null;

    protected $scheduleSymbol = null;

    public $chargeable = null;

    /**
     * @var ChargeSchedules
     */
    protected $schedule = null;

    /**
     * @var ChargeManager
     */
    protected $chargeManager = null;

    protected $warehouseId = null;

    //abstract public static function decideScheduleSymbolByRunAt($runAt);

    /**
     * @throws \Exception
     */
    final public static function getChargeableClass($type)
    {
        $chargeableClass = null;
        if (array_key_exists($type, self::$typesMap)) {
            $chargeableClass = self::$typesMap[$type]::$chargeableClass;
        }
        if (!$chargeableClass) {
            throw new \Exception('no such chargeable class defined.');
        }
        return $chargeableClass;
    }

    public static function getSchedulesCount($type, $symbol)
    {
        return ChargeSchedules::where('type', $type)->where('schedule_symbol', $symbol)->count();
    }

    /**
     * 验证时间
     * @return string
     * @throws \Exception
     */
    public static function getTypeClass($type)
    {
        if (isset(self::$typesMap[$type])) {
            return self::$typesMap[$type];
        }
        throw new \Exception('type not match');
    }

    /**
     * @param $type
     * @return mixed
     * @throws \Exception
     */
    public static function getChargeManagerClass($type)
    {
        $typeClass = self::getTypeClass($type);
        return $typeClass::$chargeManagerClass;
    }

    /**
     * @return ScheduleServer
     * @throws \Exception
     */
    final public static function makeFromExistedSchedule(string $type, $chargeable, string $scheduleSymbol)
    {
        $typeClass = self::getTypeClass($type);
        /**
         * @var $server ScheduleServer
         */
        $server = new $typeClass($chargeable, $scheduleSymbol);
        $existedOne = $server->findExistedSchedule();
        if (!$existedOne) {
            throw new ScheduleNotExistsException('makeFromExistedSchedule : schedule not exists.' . $server->msgTail());
        }
        $server->schedule = $existedOne;
        return $server;
    }

    /**
     * @return ScheduleServer
     * @throws \Throwable | ScheduleExistsException
     */
    final public static function makeNewSchedule(string $type, $chargeable, string $scheduleSymbol)
    {
        Helper::WriteLog('charge_schedule', 'makeNewSchedule START.|' . $type . '|' . $chargeable->id . '|' . $scheduleSymbol);
        try {
            $typeClass = self::getTypeClass($type);
            /**
             * @var $server ScheduleServer
             */
            $server = new $typeClass($chargeable, $scheduleSymbol);
            $server->createSchedule();
            return $server;
        } catch (\Exception $e) {
            //注意：这里只是记录了简单的$e->getMessage()。外部调用方才是负责记录详细的错误信息、发送通知等行为。
            Helper::WriteLog('charge_schedule', 'makeNewSchedule ERROR.|' . $type . '|' . $chargeable->id . '|' . $scheduleSymbol . '|' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * @return ChargeSchedules | null
     * @throws
     */
    final public static function getExistedSchedule(string $type, $chargeable, string $scheduleSymbol)
    {
        $typeClass = self::getTypeClass($type);
        /**
         * @var $server ScheduleServer
         */
        $server = new $typeClass($chargeable, $scheduleSymbol);
        $existedOne = $server->findExistedSchedule();
        if ($existedOne) {
            return $existedOne;
        }
        return null;
    }

    /**
     * @return ScheduleServer
     * @throws ScheduleExistsException | \Throwable
     */
    protected function createSchedule()
    {
        $this->validCreateSchedule();

        \DB::transaction(function () {
            $schedule = new ChargeSchedules();
            $schedule->type = static::$type;
            $schedule->type_id = $this->typeId;
            $schedule->schedule_symbol = $this->scheduleSymbol;
            $schedule->status = ChargeSchedules::STATUS_PLANNED;
            $schedule->currency = $this->chargeable->currency;

            $chargeManager = $this->getChargeManager();
            $schedule->price_table = $chargeManager->priceTable(); //用这个来扣费
            /*$chargeItems = [];
            foreach ($chargeManager->chargeItemsSelected() as $v) {
                if (is_array($v)) {
                    $chargeItems[] = $v;
                }else {
                    $chargeItems[] = $v->toArray();
                }
            }
            $schedule->charge_items = $chargeItems;*/ //用这个来生成ChargeDetail
            $schedule->plan_price_sum = ChargeSchedules::countPlanPriceSum($schedule->price_table);

            $supplement = [];
            if (isset($chargeManager->newMessage) && !empty($chargeManager->newMessage)) {
                if (is_array($chargeManager->newMessage)) {
                    $supplement['newMessages'] = $chargeManager->newMessage;
                } else {
                    $supplement['newMessages'] = [$chargeManager->newMessage];
                }
            }
            $schedule->supplement = $supplement;

            $this->creatScheduleAttributes($schedule);

            Helper::WriteLog('charge_schedule', 'makeNewSchedule SAVING.|' . json_encode($schedule->getAttributes()));
            $schedule->save();
            $this->schedule = $schedule;
        });

        return $this;
    }

    /**
     * @throws ScheduleExistsException | \Throwable
     */
    public function validCreateSchedule()
    {
        $existedOne = $this->findExistedSchedule();
        if ($existedOne) {
            throw new ScheduleExistsException('makeSchedule : schedule exists.' . $this->msgTail());
        }
        //$this->scheduleSymbol 和当前的时间范围  是否匹配 等验证。
        static::validSymbol($this->scheduleSymbol);

        //至于扣费标的本身的数据，比如储位里商品count是否>0等，应该是在相关ChargeManger里面判断的
    }

    /**
     * @return ChargeSchedules|null
     */
    protected function findExistedSchedule()
    {
        $schedule = ChargeSchedules::where('schedule_symbol', $this->scheduleSymbol)
            ->where('type', static::$type)
            ->where('type_id', $this->typeId)
            ->first();
        if ($schedule) {
            return $schedule;
        }
        return null;
    }

    /**
     * ScheduleServer constructor.
     * @param $chargeable
     * @param $scheduleSymbol
     * @throws \Exception
     */
    final protected function __construct($chargeable, string $scheduleSymbol)
    {
        static::validSymbolFormat($scheduleSymbol);
        $this->scheduleSymbol = $scheduleSymbol;

        $this->init($chargeable, $scheduleSymbol);
        $this->checkInit();
    }

    abstract protected function init($chargeable, $scheduleSymbol);

    /**
     * @throws \Exception
     */
    protected function checkInit()
    {
        //if (empty($this->chargeable->user_id)) throw new \Exception('user id can not empty.');
        if (empty($this->typeId)) {
            throw new \Exception('type id can not empty.');
        }
        if (empty($this->warehouseId)) {
            throw new \Exception('warehouse id can not empty.');
        }
    }

    /** protected to prevent cloning */
    final protected function __clone()
    {
    }

    protected function msgTail()
    {
        return ' | ' . $this->scheduleSymbol . ' | ' . static::$type . ' | ' . $this->typeId;
    }

    /**
     * @return ChargeSchedules
     * @throws \Exception
     */
    public function getSchedule()
    {
        if (!$this->schedule) {
            throw new \Exception('schedule not exists.');
        }
        return $this->schedule;
    }

    public function getScheduleDate()
    {
        if (!$this->scheduleSymbol) {
            throw new \Exception('schedule symbol not set.');
        }
        return Carbon::parse($this->scheduleSymbol)->format('Y-m-d');
    }

    /**
     * @throws
     * @return ChargeManager
     */
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = $this->_findChargeManager();
            $this->chargeManager->setChargeTerm(static::$chargeMangerTerm);
            $this->chargeManager->setMeta(['warehouse_id' => $this->warehouseId,]);
            $this->chargeManager->setScheduleService($this);
        }
        return $this->chargeManager;
    }

    /**
     * @return ChargeManager
     */
    protected function _findChargeManager()
    {
        return new static::$chargeManagerClass($this->chargeable);
    }

    /**
     * @throws \Exception
     */
    public function validForDoCharge()
    {
        $provedStatus = [
            ChargeSchedules::STATUS_PLANNED,
        ];
        if (!in_array($this->schedule->status, $provedStatus)) {
            throw new \Exception('schedule status failed while doCharge.' . $this->msgTail());
        }
    }

    /**
     * @throws \Throwable
     */
    public function doCharge()
    {
        Helper::WriteLog('charge_schedule', 'doCharge START.' . $this->msgTail());
        try {
            $this->getChargeManager()->bindSchedule()->doCharge(static::$chargeMangerTerm);

            Helper::WriteLog('charge_schedule', 'doCharge END.' . $this->msgTail());
        } catch (\Exception $e) {
            //注意：这里只是记录了简单的$e->getMessage()。外部调用方才是负责记录详细的错误信息、发送通知等行为。
            Helper::WriteLog('charge_schedule', 'doCharge ERROR.' . $this->msgTail() . '|' . $e->getMessage());
            try {
                if ($this->getSchedule()) {
                    $this->schedule->errors[] = $e->getMessage();
                    $this->schedule->save();
                }
            } catch (\Exception $scheEx) {
            }
            throw $e;
        }
    }

    /**
     * @throws \Exception
     */
    public function doChargeBefore()
    {
        $this->setScheduleCharged();
    }

    public function setScheduleCharged()
    {
        $this->schedule->status = ChargeSchedules::STATUS_CHARGED;
        $this->schedule->run_at = Carbon::now();
        $this->schedule->save();
    }

    /**
     * @param string $scheduleSymbol
     * @throws \Exception
     */
    public static function validSymbol(string $scheduleSymbol)
    {
        static::validSymbolFormat($scheduleSymbol);

        $now = Carbon::now();
        $symbolRunTime = Carbon::parse($scheduleSymbol . ' ' . static::$separateTimePoint);
        $symbolValidRunTimeStart = Carbon::make($symbolRunTime)->subSeconds(5);
        $symbolValidRunTimeEnd = Carbon::make($symbolRunTime)->addSeconds(3600 * 3);
        Helper::WriteLog('charge_schedule', 'validSymbol |' . $symbolRunTime . '|' . $symbolValidRunTimeStart . '|' . $symbolValidRunTimeEnd . '|' . $now);

        if (!$now->between($symbolValidRunTimeStart, $symbolValidRunTimeEnd)) {
            throw new \Exception('This Schedule Symbol can not be run right now. |' . $scheduleSymbol);
        }
    }

    /**
     * @param string $scheduleSymbol
     * @throws \Exception
     */
    public static function validSymbolFormat(string $scheduleSymbol)
    {
        if (\Illuminate\Support\Carbon::parse($scheduleSymbol)->format('Y-m-d') !== $scheduleSymbol) {
            throw new \Exception('scheduleSymbol format failed.' . $scheduleSymbol);
        }
    }

    protected function planRunAt()
    {
        return Carbon::parse($this->scheduleSymbol . ' ' . static::$separateTimePoint);
    }

    protected function creatScheduleAttributes(ChargeSchedules $schedule)
    {
        $schedule->plan_run_at = $this->planRunAt()->format('Y-m-d H:i:s');
    }
}
