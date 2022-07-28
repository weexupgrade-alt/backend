<?php

namespace App\Console\Commands\Manuals\MountedCount;

use App\BulkCommodity;
use App\BulkWarehouseBox;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\InventoryLog;
use App\ModelLog;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;

class BatchSpecScatPutAway extends Command
{

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mounted:BatchSpecScatPutAway';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'BatchSpecScatPutAway';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    public static function log($msg) {
        Helper::writeLog('mounted_count', $msg);
    }

    public function handle()
    {
        /*$conf = array(
            array("val0"=>"X00ABCDEFG","val1"=>"38","val2"=>"NC1"),
            array("val0"=>"6793274299","val1"=>"63","val2"=>"CA1"),
        );*/

        /*$conf = array(
            array("val0"=>"116Q-LIGHT-GREY","val1"=>"38","val2"=>"NC1"),
            array("val0"=>"116Q-NATURAL","val1"=>"63","val2"=>"NC1"),
            array("val0"=>"116F-LIGHT-GREY","val1"=>"23","val2"=>"NC1"),
            array("val0"=>"116F-NATURAL","val1"=>"41","val2"=>"NC1"),
            array("val0"=>"111Q-LIGHT-BLUE","val1"=>"19","val2"=>"NC1"),
            array("val0"=>"111Q-NVAY-BLUE","val1"=>"21","val2"=>"NC1"),
            array("val0"=>"111F-LIGHT-BLUE","val1"=>"14","val2"=>"NC1"),
            array("val0"=>"111F-NVAY-BLUE","val1"=>"16","val2"=>"NC1"),
            array("val0"=>"111T-LIGHT-BLUE","val1"=>"3","val2"=>"NC1"),
            array("val0"=>"111T-NVAY-BLUE","val1"=>"6","val2"=>"NC1"),
            array("val0"=>"112Q-DARK-GREY","val1"=>"32","val2"=>"NC1"),
            array("val0"=>"112Q-LIGHT-GREY","val1"=>"27","val2"=>"NC1"),
            array("val0"=>"112F-DARK-GREY","val1"=>"24","val2"=>"NC1"),
            array("val0"=>"112F-LIGHT-GREY","val1"=>"26","val2"=>"NC1"),
            array("val0"=>"112T-DARK-GREY","val1"=>"9","val2"=>"NC1"),
            array("val0"=>"112T-LIGHT-GREY","val1"=>"8","val2"=>"NC1"),
            array("val0"=>"A-96556-ORB-S","val1"=>"6","val2"=>"CA1"),
            array("val0"=>"X002TEZ4P7","val1"=>"38","val2"=>"CA1"),
            array("val0"=>"8229400716","val1"=>"4","val2"=>"CA1"),
            array("val0"=>"8229400706","val1"=>"2","val2"=>"CA1"),
            array("val0"=>"903K-BEIGE","val1"=>"1","val2"=>"NC1"),
        );*/

        \DB::transaction(function () use ($conf) {
            foreach ($conf as $v) {
                $commodity = BulkCommodity::query()->where('barCode', $v['val0'])->get();
                if ($commodity->count() !== 1) {
                    $errMsg = 'barcode duplicated or not found.' . $v['val0'];
                    $this->comment($errMsg);
                    throw new \Exception('barcode duplicated or not found.' . $v['val0']);
                }
                $commodity = $commodity->first();
                $warehouse = Warehouse::query()->where('code', $v['val2'])->first();
                $logMeta = [
                    'for 2022-07-28:09 csv from james.'
                ];
                $count = $v['val1'];
                $this->comment('commodity='.$commodity->id.' |warehouse='.$warehouse->id.' count=|'.$count);
                //SpecNewContainerScatPutAway::deal($commodity->user_id, $commodity->id, $warehouse->id,  $count,  false,  $logMeta);
            }
        });
    }
 }
