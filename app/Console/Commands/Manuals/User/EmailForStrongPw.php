<?php

namespace App\Console\Commands\Manuals\User;

use App\Helper;
use App\Services\Internal\Sender\SenderService;
use App\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

class EmailForStrongPw extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:user:email-for-strong-pw';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '给未验证密码用户发邮件';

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
        $this->comment('>>> IDS:' . json_encode($ids));
        foreach ($ids as $_id) {
            try {
                $user = User::findOrFail($_id);
                if ($user->id === 80000) { //测试一个成功后，再放开群发。
                    Helper::writeLog('scan_strong_pw', 'SEND EMAIL START :' . $_id . '|' . $user->email);
                    $sender = app(SenderService::class);
                    $sender->email(
                        $user->email,
                        'strong-pwd',
                        $user->username,
                        'zipto用户安全性建议',
                        ['username' => $user->username]
                    );
                    Helper::writeLog('scan_strong_pw', 'SEND EMAIL END :' . $_id);

                    $key = ScanStrongPw::KEY_SCAN_STRONG_CLIENTS . '|EMAILED';
                    Redis::sadd($key, $user->id);
                    Redis::expire($key, 86400 * 7);
                }
            } catch (\Exception $e) {
                Helper::writeLog('scan_strong_pw', 'SEND EMAIL ERROR :' . $_id . '|' . $e->getMessage());
            }
        }
    }
}
