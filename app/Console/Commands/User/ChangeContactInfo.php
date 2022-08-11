<?php

namespace App\Console\Commands\User;

use App\Helper;
use App\Mail\UserRegister;
use App\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class ChangeContactInfo extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'user:ChangeContactInfo {--save=0}';


    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '给用户修改邮箱和手机等。';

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
        $data = [
            [
                'user_id' => 81009,
                'email' => '222@test.com',
                'mobile' => 22212345678,
            ],
            [
                'user_id' => 81144,
                'email' => '333@163.COM',
                'mobile' => 11112345,
            ],
        ];
        /*$data = [
            [
                'user_id' => 81474,
                'email' => 'LYNN_WEIMENGHUAN@163.COM',
                'mobile' => 13349095605,
            ],
            [
                'user_id' => 82683,
                'email' => '766161424@qq.com',
                'mobile' => 15255796811,
            ],
            [
                'user_id' => 81054,
                'email' => 'robin@dockcase.com',
                'mobile' => 15243690087,
            ],
            [
                'user_id' => 82327,
                'email' => '1535029941@qq.com',
                'mobile' => 15362428356,
            ],
            [
                'user_id' => 82161,
                'email' => '1341513958@qq.com',
                'mobile' => 13790105662,
            ],
            [
                'user_id' => 82238,
                'email' => '1076353906@qq.com',
                'mobile' => 13928480408,
            ],
        ];*/
        $toSave = $this->option('save') == 1 ? true : false;
        $this->comment('START: save='.(int)$toSave);
        $mobileCountryCode = 86;
        foreach ($data as &$d) {
            $user = User::findOrFail($d['user_id']);

            $exEmail = User::query()->where('email', $d['email'])->first();
            if ($exEmail && $exEmail->user_id !== $user->id) {
                throw new \Exception('email='.$d['email'].' already used by user'.$exEmail->id);
            }

            $exMobile = User::query()->where('mobile', (string)$d['mobile'])->first();
            if ($exMobile && $exMobile->user_id !== $user->id) {
                throw new \Exception('mobile='.$d['mobile'].' already used by user'.$exMobile->id);
            }

            $d['user'] = $user;
        }
        foreach ($data as $v) {
            $user = $v['user'];

            $this->line('User='.$user->id.' email='.$v['email']);
            $toSave && $user->changeEmail($v['email'], true);

            $this->line('User='.$user->id.' mobile='.$v['mobile']);
            $toSave && $user->changeMobile($v['mobile'], $mobileCountryCode);
        }
        $this->comment('END');
    }
 }
