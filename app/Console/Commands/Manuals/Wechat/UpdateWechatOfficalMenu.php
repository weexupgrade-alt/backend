<?php

namespace App\Console\Commands\Manuals\Wechat;

use Illuminate\Console\Command;
use EasyWeChat;

class UpdateWechatOfficalMenu extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:wechat:update-menu';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'update wecaht offical account custom menu';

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
     *
     * @return int
     */
    public function handle()
    {
        $app = EasyWeChat::officialAccount();
        $originMenu = $app->menu->current();

        dump('origin menu', $originMenu);

        $newMenu = [
            [
                'name' => '公司简介',
                'sub_button' => [
                    [
                        'type' => 'view',
                        'name' => '关于我们',
                        'url' => 'https://mp.weixin.qq.com/s?__biz=MzI2NzQ5MTE4MQ%3D%3D&mid=100001801&idx=1&sn=c664afeda05fb3e03dd993a50045af7f&chksm=6aff4a0b5d88c31d3c950450a0563087c982a182a5ef8e768d28c27976450caed8885a845278#rd',
                    ],
                    [
                        'type' => 'view',
                        'name' => '公司网站',
                        'url' => 'http://www.zipto.cn',
                    ],
                    [
                        'type' => 'view',
                        'name' => '五周年宣传片',
                        'url' => 'http://mp.weixin.qq.com/s?__biz=MzI2NzQ5MTE4MQ==&mid=2247485345&idx=1&sn=b9c4cd7209574484f6960baaf62b80f1&chksm=eaff45a3dd88ccb59a9aff83dd3f60e940fa6336ab5b339c7c02880304f6cb5ec36a5f736922&scene=18#wechat_redirect',
                    ],
                    [
                        'type' => 'media_id',
                        'name' => '联系我们',
                        'media_id' => 'arcfDVrmWgkw4aKJoySQ6o2beXf3wzFRIah4YSJQ00g',
                    ],
                ],
            ],
            [
                'name' => '服务项目',
                'sub_button' => [
                    [
                        'type' => 'view',
                        'name' => '我们的业务',
                        'url' => 'https://mp.weixin.qq.com/s?__biz=MzI2NzQ5MTE4MQ%3D%3D&mid=100001708&idx=1&sn=3f356f8752ca0f9ad209afc362552e87&chksm=6aff45ae5d88ccb8558d479da433b754ea3a0cd5d0bd15b6cd9ab276e680573c494724cbb9de#rd',
                    ],
                    [
                        'type' => 'view',
                        'name' => '货物动态',
                        'url' => 'https://api.zipto.cn/weixin/auto-login',
                    ],
                ],
            ],
            [
                'type' => 'view',
                'name' => '限时促销',
                'url' => 'https://mp.weixin.qq.com/mp/homepage?__biz=MzI2NzQ5MTE4MQ==&hid=4&sn=6b7037f950afaf0d86e570012149b4ed&scene=18',
            ],
        ];

        dump('new menu', $newMenu);
        $rs = $app->menu->create($newMenu);

        dump($rs);
    }
}
