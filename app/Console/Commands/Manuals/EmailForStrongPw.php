<?php

namespace App\Console\Commands\Manuals;

use App\AdminUser;
use App\Helper;
use App\Mail\UserRegister;
use App\Mail\UserStrongPwd;
use App\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;

class EmailForStrongPw extends Command
{

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'email:forStrongPw';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'email:forStrongPw';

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
        set_time_limit(0);
        $ids = Redis::smembers(ScanStrongPw::KEY_SCAN_STRONG_CLIENTS);
        $this->comment('>>> IDS:'.json_encode($ids));
        foreach ($ids as $_id) {
            try {
                $user = User::findOrFail($_id);
                if ($user->id === 80000) { //测试一个成功后，再放开群发。
                    Helper::writeLog('scan_strong_pw', 'SEND EMAIL START :'.$_id.'|'.$user->email);
                    Mail::to($user->email)->send(new UserStrongPwd($user));
                    Helper::writeLog('scan_strong_pw', 'SEND EMAIL END :'.$_id);
                    
                    $key = ScanStrongPw::KEY_SCAN_STRONG_CLIENTS . '|EMAILED';
                    Redis::sadd($key, $user->id);
                    Redis::expire($key, 3600*3);
                }
            }catch (\Exception $e) {
                Helper::writeLog('scan_strong_pw', 'SEND EMAIL ERROR :'.$_id.'|'.$e->getMessage());
            }
        }
    }
 }
