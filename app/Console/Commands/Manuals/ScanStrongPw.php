<?php

namespace App\Console\Commands\Manuals;

use App\AdminUser;
use App\Helper;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;

class ScanStrongPw extends Command
{

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'scan:StrongPw';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'scan:StrongPw';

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
     * @return void
     * @throws
     */
    public function handle()
    {
        //这里应该按月份倒序、时间倒序来查, 确保某用户最新的密码通过验证就不会再验证了。

        $tableTimeOldest = Carbon::parse('2021-11-01');
        $currentTableTime = Carbon::now();
        $matchData = [];

        while (1) {
            $tableName = 'log_request_month_' . $currentTableTime->format('Ym');
            Helper::writeLog('scan_strong_pw', 'TABLE START:'.$tableName);
            $hostLogins = DB::table($tableName)
                ->where('route', 'admin.login')
                ->where('db_all_count', '>', 2)
                ->orderBy('created_at', 'desc') //按时间倒序很重要
                ->get();

            foreach($hostLogins as $row) {
                $rowBody = json_decode($row->body, true);
                if (!isset($rowBody['username']) || !isset($rowBody['password'])) continue;

                $nextRow = DB::table($tableName)
                    ->where('id', $row->id+1)
                    ->first();
                if (!$nextRow || $nextRow->route !== 'admin.dashboard') continue;

                $adminUser = AdminUser::where('username', $rowBody['username'])->first();
                if (!$adminUser) continue;
                if (isset($matchData[$adminUser->id])) continue;

                Helper::writeLog('scan_strong_pw', 'NEW HOST START:'.$adminUser->id);
                $matchData[$adminUser->id] = ['username' => $adminUser->username];
                $matchData[$adminUser->id]['fails'] = false;
                $validator = Validator::make($rowBody, [
                    'password' => Helper::strongPasswordValidations(),
                ]);
                if ($validator->fails()) {
                    $matchData[$adminUser->id]['fails'] = true;
                }
            }

            $currentTableTime = $currentTableTime->subMonth();
            $this->comment($currentTableTime->format('YmdHis'));
            if ($currentTableTime->lt($tableTimeOldest)) break;
        }

        Helper::writeLog('scan_strong_pw', 'DATA :'.json_encode($matchData));
    }
 }
