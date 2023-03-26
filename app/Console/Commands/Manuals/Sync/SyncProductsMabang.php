<?php

namespace App\Console\Commands\Manuals\Sync;

use Illuminate\Console\Command;
use App\Services\ERP\MaBangService;
use App\Commodity;
use App\User;

class SyncProductsMabang extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:sync:products-mabang
                            {--skip=0} {--limit=0} {--save=0} {--userid=0} {--commodityid=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '推送所有开通马帮的客户的产品信息到马帮系统';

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
     * @return mixed
     */
    public function handle()
    {
        $this->warn('该服务已停用');
        return;

        $mabangService = new MaBangService();
        $mabangUsers = User::where('erp_name', User::ERP_MABANG)->whereNotNull('erp_access_token')->get();

        foreach ($mabangUsers as $user) {
            $query = Commodity::query();

            if ($this->option('commodityid') != 0) {
                $query = $query->where('id', $this->option('commodityid'));
            }

            if ($this->option('skip') != 0) {
                $query = $query->skip($this->option('skip'));
            }

            if ($this->option('limit') != 0) {
                $query = $query->take($this->option('limit'));
            }

            if ($this->option('userid') != 0 && $user->id != $this->option('userid')) {
                continue;
            }

            $commodites = $query->where('user_id', $user->id)->get();
            $this->line("用户{$user->id} 待同步产品{$commodites->count()}个...");

            if ($commodites->count() == 0) {
                continue;
            }

            if ($this->option('save') == 1) {
                $mabangService->sendHwcProduct($user, $commodites);
            }
        }
    }
}
