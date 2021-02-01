<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ExportCode extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'export:code';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '';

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
        $arr = [
            '海外仓头程预报系统' => [
            ],
            '海外仓操作分拣系统' => [
            ],
            '海外仓退仓换标系统' => [
            ],
            '海外仓大宗转运系统' => [
            ],
            '海外仓快递包裹直发系统 （虚拟仓）' => [
            ],
            '海外仓三方订单履约系统（WF / Walmart）' => [
            ],
            '海外仓维修检测系统' => [
            ],
        ];
    }
}
