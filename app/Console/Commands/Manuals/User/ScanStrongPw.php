<?php

namespace App\Console\Commands\Manuals\User;

use App\AdminUser;
use App\Helper;
use App\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;

class ScanStrongPw extends Command
{
    public const KEY_SCAN_STRONG_CLIENTS = Helper::REDIS_KEY_PREFIX . 'SCAN_STRONG_PW:CLIENTS';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:user:scan-strong-pw {--type=""}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '扫描用户 password_verify';// @codingStandardsIgnoreLine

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

        $scanType = $this->option('type');
        $tableTimeOldest = Carbon::parse('2021-11-01');
        $currentTableTime = Carbon::now();

        if ('host' === strtolower($scanType)) {
            $matchData = $this->scanHost($tableTimeOldest, $currentTableTime);
        } elseif ('client' === strtolower($scanType)) {
            $matchData = $this->scanClient($tableTimeOldest, $currentTableTime);
        } else {
            throw new \Exception('type error');
        }

        $failsData = [];
        foreach ($matchData as $k => $m) {
            if ($m['fails'] === true) {
                $failsData[$k] = $m;
            }
        }

        $this->comment('Fail lists:');
        $this->comment(implode(',', array_keys($failsData)));
        $this->comment('>>> COUNTS:' . count($failsData));
        Helper::writeLog('scan_strong_pw', 'DATA :' . json_encode($matchData));
    }

    protected function scanHost($tableTimeOldest, $currentTableTime)
    {
        $matchData = [];

        while (1) {
            $tableName = 'log_request_month_' . $currentTableTime->format('Ym');
            Helper::writeLog('scan_strong_pw', 'TABLE START:' . $tableName);
            $hostLogins = DB::table($tableName)
                ->where('route', 'admin.login')
                ->where('db_all_count', '>', 2)
                ->orderBy('created_at', 'desc') //按时间倒序很重要
                ->get();

            foreach ($hostLogins as $row) {
                $rowBody = json_decode($row->body, true);
                if (!isset($rowBody['username']) || !isset($rowBody['password'])) {
                    continue;
                }

                $nextRow = DB::table($tableName)
                    ->where('id', $row->id + 1)
                    ->first();
                if (!$nextRow || $nextRow->route !== 'admin.dashboard') {
                    continue;
                }

                $adminUser = AdminUser::where('username', $rowBody['username'])->first();
                if (!$adminUser) {
                    continue;
                }
                if (isset($matchData[$adminUser->id])) {
                    continue;
                }

                Helper::writeLog('scan_strong_pw', 'NEW HOST START:' . $adminUser->id);
                $matchData[$adminUser->id] = ['username' => $adminUser->username];
                //if (!app()->environment('production')) $matchData[$adminUser->id] = ['pw' => $rowBody['password']]; //仅本地开发环境调试用,线上禁止使用
                $matchData[$adminUser->id]['fails'] = false;
                $validator = Validator::make($rowBody, [
                    'password' => Helper::strongPasswordValidations(['min:8']),
                    /*'password' => [
                        'min:8',
                        'regex:/[a-z]/',      // must contain at least one lowercase letter
                        'regex:/[A-Z]/',      // must contain at least one uppercase letter
                        'regex:/[0-9]/',      // must contain at least one digit
                        'regex:/[~!@#$%^&*?_-]/', // must contain a special character
                    ]*/
                ]);
                if ($validator->fails()) {
                    $matchData[$adminUser->id]['fails'] = true;
                    $adminUser->password_verify = 0;
                    $adminUser->save();
                }
            }

            $currentTableTime = $currentTableTime->subMonth();
            $this->comment($currentTableTime->format('YmdHis'));
            if ($currentTableTime->lt($tableTimeOldest)) {
                break;
            }
        }

        return $matchData;
    }

    protected function scanClient($tableTimeOldest, $currentTableTime)
    {
        $matchData = [];

        while (1) {
            $tableName = 'log_request_month_' . $currentTableTime->format('Ym');
            Helper::writeLog('scan_strong_pw', 'TABLE START:' . $tableName);
            $clientLogins = DB::table($tableName)
                ->where('path', 'login')
                ->orderBy('created_at', 'desc') //按时间倒序很重要
                ->get();

            foreach ($clientLogins as $row) {
                $rowBody = json_decode($row->body, true);
                if (!isset($rowBody['username']) || !isset($rowBody['password'])) {
                    continue;
                }

                $nextRow = DB::table($tableName)
                    ->where('id', $row->id + 1)
                    ->first();
                //if ($nextRow) Helper::writeLog('scan_strong_pw', 'TABLE :'.json_encode($nextRow));
                if (!$nextRow || $nextRow->user_id !== $row->user_id || ($nextRow->route !== 'home.me' && $nextRow->route !== 'user.dashboard')) {
                    continue;
                }

                $user = User::where('username', $rowBody['username'])->first();
                if (!$user) {
                    continue;
                }
                if (isset($matchData[$user->id])) {
                    continue;
                }

                Helper::writeLog('scan_strong_pw', 'NEW CLIENT START:' . $user->id);
                $matchData[$user->id] = ['username' => $user->username];
                //if (!app()->environment('production')) $matchData[$user->id] = ['pw' => $rowBody['password']]; //仅本地开发环境调试用,线上禁止使用
                $matchData[$user->id]['fails'] = false;
                $validator = Validator::make($rowBody, [
                    'password' => Helper::strongPasswordValidations(['min:8']),
                ]);
                if ($validator->fails()) {
                    $matchData[$user->id]['fails'] = true;
                    //client的id，就保存在redis里面等待使用
                    $key = static::KEY_SCAN_STRONG_CLIENTS;
                    Redis::sadd($key, $user->id);
                    Redis::expire($key, 3600 * 3);
                }
            }

            $currentTableTime = $currentTableTime->subMonth();
            $this->comment($currentTableTime->format('YmdHis'));
            if ($currentTableTime->lt($tableTimeOldest)) {
                break;
            }
        }

        return $matchData;
    }
}
