<?php

namespace App\Console\Commands\Manuals\Charge;

use App\ChargeDetail;
use App\ChargeSchedules;
use App\Services\Charge\Schedule\ScheduleServer;
use Carbon\Carbon;
use Illuminate\Console\Command;

class CompareNoSchedules extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:charge:compare-no-schedules  {--type=""} {--symbol=""}';

    //sample: php artisan manuals:charge:compare-no-schedules --type='commodity_storage' --symbol='2022-03-19'

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '比较和不使用扣费计划有何不同。';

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
     * @throws
     * @return mixed
     */
    public function handle()
    {
        $type = $this->option('type');
        $scheduleSymbol = $this->option('symbol');
        if (empty($type) || empty($scheduleSymbol)) {
            throw new \Exception('params');
        }

        $now = Carbon::now();
        $originDetailsCreateAfter = Carbon::make($now)->subSeconds(3600 * 2);

        $schedulePlanTotal = ChargeSchedules::allPlanPriceTotal($type, $scheduleSymbol);
        //$scheduleChargedTotal = ChargeSchedules::allChargedPriceTotal($type, $scheduleSymbol);

        $chargeableClass = ScheduleServer::getChargeableClass($type);

        $scheduleDetails = ChargeDetail::query()
            ->join('charge_schedules', 'charge_details.charge_schedules_id', '=', 'charge_schedules.id')
            ->where('charge_schedules.type', $type)
            ->where('charge_schedules.schedule_symbol', $scheduleSymbol)
            ->get();

        $scheduleDetailsTotalPrice = 0;
        $originDetailsTotalPrice = 0;
        $differenceLists = [];
        foreach ($scheduleDetails as $sDetail) {
            $scheduleDetailsTotalPrice += $sDetail->amount;
            $oDetail = ChargeDetail::query()
                ->where('chargeable_type', $chargeableClass)
                ->whereNull('charge_schedules_id')
                ->where('chargeable_id', $sDetail->chargeable_id)
                ->where('created_at', '>', $originDetailsCreateAfter)
                ->orderBy('created_at', 'desc')
                ->first();
            if (!$oDetail) {
                $this->comment('No origin details found:' . $sDetail->chargeable_type . '|' . $sDetail->chargeable_id);
                continue;
            }
            $originDetailsTotalPrice += $oDetail->amount;

            $sMeta = $sDetail->getRawOriginal('meta');
            $oMeta = $oDetail->getRawOriginal('meta');
            $sDetail = $sDetail->toArray();
            $oDetail = $oDetail->toArray();
            $compareList = ['user_id', 'plan_amount', 'amount', 'name'];
            //$compareList[] = 'meta';
            $diffs = [];
            foreach ($compareList as $cField) {
                if ($oDetail[$cField] !== $sDetail[$cField]) {
                    $diffs[$cField] = ['s' => $sDetail[$cField], 'o' => $oDetail[$cField]];
                }
            }

            if (is_array($sDetail['meta'])) {
                $meta_diffs = self::arrayRecursiveDiff($sDetail['meta'], $oDetail['meta']);
                if (!empty($meta_diffs)) {
                    unset($meta_diffs['logMeta']['last_executed_at']);
                    if (count($meta_diffs['logMeta']) <= 0) {
                        unset($meta_diffs['logMeta']);
                    }
                    if (!empty($meta_diffs)) {
                        $diffs['meta'] = $meta_diffs;
                    }
                }
            }
            /*$meta_comp = json_decode($sMeta) == json_decode($oMeta);
            if (!$meta_comp) {
                $diffs['meta'] = 111;
            }*/

            if (count($diffs) > 0) {
                $differenceLists[$sDetail['charge_schedules_id']] = $diffs;
            }
        }

        $this->comment('END');

        $this->comment('totalPrice lists:' . json_encode([$schedulePlanTotal, $scheduleDetailsTotalPrice, $originDetailsTotalPrice]));

        $this->comment('differences lists:');
        print_r($differenceLists);

        $this->comment('differences count = ' . count($differenceLists));
    }

    private static function arrayRecursiveDiff($aArray1, $aArray2)
    {
        $aReturn = array();

        foreach ($aArray1 as $mKey => $mValue) {
            if (array_key_exists($mKey, $aArray2)) {
                if (is_array($mValue)) {
                    $aRecursiveDiff = self::arrayRecursiveDiff($mValue, $aArray2[$mKey]);
                    if (count($aRecursiveDiff)) {
                        $aReturn[$mKey] = $aRecursiveDiff;
                    }
                } else {
                    if ($mValue != $aArray2[$mKey]) {
                        $aReturn[$mKey] = $mValue;
                    }
                }
            } else {
                $aReturn[$mKey] = $mValue;
            }
        }
        return $aReturn;
    }
}
