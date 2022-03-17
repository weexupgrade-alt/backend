<?php

namespace App\Services\Charge\Schedule;

use App\BulkStorageHistory;
use App\Exceptions\ChargeSchedules\ScheduleExistsException;
use App\Exceptions\ChargeSchedules\ScheduleNotExistsException;
use App\Models\ChargeSchedules;
use App\Services\Charge\Manager\ChargeManager;
use App\WarehousesStorageCommodity;

abstract class ScheduleServer
{
    CONST TYPE_COMMODITY_STORAGE_DAILY = 'commodity_storage_daily';
    CONST TYPE_BULK_STORAGE_HISTORY_DAILY = 'bulk_storage_history_daily';

    CONST SCHEDULE_TYPE_DAILY = 'daily';

    protected static $typesMap = [
        WarehousesStorageCommodity::class => [
            self::TYPE_COMMODITY_STORAGE_DAILY => ScheduleCommodityStorageDaily::class,
        ],
        BulkStorageHistory::class => [
            self::TYPE_BULK_STORAGE_HISTORY_DAILY => ScheduleBulkStorageDaily::class,
        ],
    ];

    public static $type = null;

    public static $scheduleType = null;

    public static $chargeMangerTerm = null;

    protected static $separateTimePoint = null;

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
     * @return string
     * @throws \Exception
     */
    private static function checkAndGetTypeClass($type, $chargeable)
    {
        $chargeableClass = get_class($chargeable);
        if (isset(self::$typesMap[$chargeableClass]) && isset(self::$typesMap[$chargeableClass][$type])) {
            return self::$typesMap[$chargeableClass][$type];
        }
        throw new \Exception('type not match');
    }

    /**
     * @return ScheduleServer
     * @throws \Exception
     */
    final public static function makeFromExistedSchedule(string $type, $chargeable, string $scheduleSymbol)
    {
        $typeClass = self::checkAndGetTypeClass($type, $chargeable);
        /**
         * @var $server ScheduleServer
         */
        $server = new $typeClass($chargeable, $scheduleSymbol);
        $existedOne = $server->findExistedSchedule();
        if (!$existedOne) {
            throw new ScheduleNotExistsException('makeSchedule : schedule not exists.'.$server->errTail());
        }
        $server->schedule = $existedOne;
        return $server;
    }

    /**
     * @return ScheduleServer
     * @throws \Exception | ScheduleExistsException
     */
    final public static function makeNewSchedule(string $type, $chargeable, string $scheduleSymbol)
    {
        $typeClass = self::checkAndGetTypeClass($type, $chargeable);
        /**
         * @var $server ScheduleServer
         */
        $server = new $typeClass($chargeable, $scheduleSymbol);
        $server->createSchedule();
        return $server;
    }

    /**
     * @return ScheduleServer
     * @throws ScheduleExistsException
     */
    protected function createSchedule()
    {
        $this->validMakeNewSchedule();

        $schedule = new ChargeSchedules();
        $schedule->type = static::$type;
        $schedule->type_id = $this->typeId;
        $schedule->schedule_symbol = $this->scheduleSymbol;
        $schedule->xxx = xxxx;
        $schedule->xxx = xxxx;
        $schedule->xxx = xxxx;
        $schedule->xxx = xxxx;

        $chargeManager = $this->getChargeManager();
        $schedule->price_table = $chargeManager->priceTable(); //用这个来扣费
        $schedule->charge_items = $chargeManager->chargeItemsSelected(); //TODO 用这个来生成ChargeDetail
        $schedule->status = ChargeSchedules::STATUS_PLANNED;
        $schedule->save();

        $this->schedule = $schedule;
        return $this;
    }

    /**
     * @throws ScheduleExistsException
     */
    public function validMakeNewSchedule() {
        $existedOne = $this->findExistedSchedule();
        if ($existedOne) {
            throw new ScheduleExistsException('makeSchedule : schedule exists.'.$this->errTail());
        }
        //TODO 判断时间等，$scheduleSymbol和当前实际时间，是否有较大差异？如果有差异，怎么办？能不能自动补扣？自动补扣可能就被投诉了。
        //TODO 等等各种极端情况，都要问JAMES确认。
        //TODO $this->scheduleSymbol 和当前的时间范围  是否匹配 等验证。可以单独封装一个方法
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
        if($schedule) {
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
    final private function __construct($chargeable, $scheduleSymbol)
    {
        $this->init($chargeable, $scheduleSymbol);
        $this->checkInit();
    }

    abstract protected function init($chargeable, $scheduleSymbol);

    /** protected to prevent cloning */
    protected function __clone()
    {
    }

    /**
     * @throws \Exception
     */
    protected function checkInit()
    {
        if (empty($this->chargeable->user_id)) throw new \Exception('user id can not empty.');
        if (empty($this->typeId)) throw new \Exception('type id can not empty.');
        if (empty($this->warehouseId)) throw new \Exception('warehouse id can not empty.');
        if (empty($this->scheduleSymbol)) throw new \Exception('scheduleSymbol id can not empty.');
    }

    protected function errTail()
    {
        return ' | '.$this->scheduleSymbol.' | '.static::$type.' | '.$this->typeId;
    }

    /**
     * @return ChargeSchedules
     * @throws \Exception
     */
    public function getSchedule()
    {
        if (!$this->schedule) throw new \Exception('schedule not exists.');
        return $this->schedule;
    }

    /**
     * @return ChargeManager
     */
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = $this->_findChargeManager();
            $this->chargeManager->setMeta(['warehouse_id' => $this->warehouseId,]);
            $this->chargeManager->setScheduleService($this);
        }
        return $this->chargeManager;
    }

    /**
     * @return ChargeManager
     */
    abstract protected function _findChargeManager();

    /**
     * @throws \Exception
     */
    public function validDoCharge()
    {
        $provedStatus = [
            ChargeSchedules::STATUS_PLANNED,
            ChargeSchedules::STATUS_FAILED,
        ];
        if (!in_array($this->schedule->status, $provedStatus)) {
            throw new \Exception('schedule status failed while doCharge.'.$this->errTail());
        }
        //TODO 在ChargeManager里面再检查一些，现有的或者其它的。比如schedule的type和scheduleService的type是否匹配之类？
    }

    /**
     * @throws \Exception
     */
    public function doCharge()
    {
        $this->getChargeManager()->bindSchedule()->doCharge(static::$chargeMangerTerm);
    }

    public function doChargeBefore()
    {
        //TODO 更新schedule的status, run_at等等。
    }
}
