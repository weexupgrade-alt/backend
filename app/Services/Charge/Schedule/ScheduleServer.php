<?php

namespace App\Services\Charge\Schedule;

use App\BulkStorageHistory;
use App\Exceptions\ChargeSchedules\ScheduleExistsException;
use App\Exceptions\ChargeSchedules\ScheduleNotExistsException;
use App\Models\ChargeSchedules;
use App\Services\Charge\Manager\ChargeManager;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;

abstract class ScheduleServer
{
    CONST TYPE_COMMODITY_STORAGE_DAILY = 'commodity_storage_daily';

    CONST SCHEDULE_TYPE_DAILY = 'daily';

    protected static $typesMap = [
        WarehousesStorageCommodity::class => [
            self::TYPE_COMMODITY_STORAGE_DAILY => ScheduleCommodityStorageDaily::class,
        ],
    ];

    public static $type = null;

    public static $scheduleType = null;

    public static $chargeMangerTerm = null;

    protected static $separateTimePoint = null;  //注意时区，现在项目DB里都是北京时间，那这里只能先按北京时区配置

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
        $this->validCreateSchedule();

        $schedule = new ChargeSchedules();
        $schedule->type = static::$type;
        $schedule->type_id = $this->typeId;
        $schedule->schedule_symbol = $this->scheduleSymbol;
        $schedule->status = ChargeSchedules::STATUS_PLANNED;

        $chargeManager = $this->getChargeManager();
        $schedule->price_table = $chargeManager->priceTable(); //用这个来扣费
        $schedule->charge_items = $chargeManager->chargeItemsSelected(); //用这个来生成ChargeDetail

        //TODO 这里是否需要验证：price_table和charge_items的返回，是否正确等
        //TODO 对于生成priceTable、chargeItems的时候，怎么判断是否成功？而如果是失败了or出错了，schedule这边应该怎么处理？
        //TODO 是照样生成且记录错误、还是不生成然后抛错？？（现在manger里面好像不抛错的\弱检查\没有明确的检查函数。业务的检查一定要归到manger这边）

        $this->creatScheduleAttributes($schedule);

        $schedule->save();

        $this->schedule = $schedule;
        return $this;
    }

    abstract protected function creatScheduleAttributes(ChargeSchedules $schedule);

    /**
     * @throws ScheduleExistsException
     */
    public function validCreateSchedule() {
        $existedOne = $this->findExistedSchedule();
        if ($existedOne) {
            throw new ScheduleExistsException('makeSchedule : schedule exists.'.$this->errTail());
        }
        //TODO 判断时间等，$scheduleSymbol和当前实际时间，是否有较大差异？如果有差异，怎么办？能不能自动补扣？自动补扣可能就被投诉了。
        //TODO 等等各种极端情况，都要问JAMES确认。
        //TODO $this->scheduleSymbol 和当前的时间范围  是否匹配 等验证。可以单独封装一个方法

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
    final protected function __construct($chargeable, string $scheduleSymbol)
    {
        static::validSymbolFormat($scheduleSymbol);
        $this->scheduleSymbol = $scheduleSymbol;

        $this->init($chargeable, $scheduleSymbol);
        $this->checkInit();
    }

    abstract protected static function validSymbolFormat(string $scheduleSymbol);

    abstract protected function init($chargeable, $scheduleSymbol);

    /**
     * @throws \Exception
     */
    protected function checkInit()
    {
        if (empty($this->chargeable->user_id)) throw new \Exception('user id can not empty.');
        if (empty($this->typeId)) throw new \Exception('type id can not empty.');
        if (empty($this->warehouseId)) throw new \Exception('warehouse id can not empty.');
    }

    /** protected to prevent cloning */
    final protected function __clone()
    {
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
            ChargeSchedules::STATUS_CHARGE_FAILED,
        ];
        if (!in_array($this->schedule->status, $provedStatus)) {
            throw new \Exception('schedule status failed while doCharge.'.$this->errTail());
        }
        //TODO 再检查一些，现有的或者其它的。(再想想有没有)
    }

    /**
     * @throws \Throwable
     */
    public function doCharge()
    {
        $this->getChargeManager()->bindSchedule()->doCharge(static::$chargeMangerTerm);
    }

    /**
     * @throws \Exception
     */
    public function doChargeBefore()
    {
        $this->validDoCharge();

        $this->schedule->status = ChargeSchedules::STATUS_CHARGED;
        $this->schedule->run_at = Carbon::now();
        $this->schedule->save();
    }
}
