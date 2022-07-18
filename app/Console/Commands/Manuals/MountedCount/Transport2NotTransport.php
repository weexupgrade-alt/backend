<?php

namespace App\Console\Commands\Manuals;

use App\BulkCommodity;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\InventoryLog;
use App\Services\Charge\Manager\ChargeManager;
use App\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;

class Transport2NotTransport extends Command
{

    CONST LOG = 'transport_2_not';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mounted:Transport2NotTransport';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '把转运的换成非转运的';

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
        $userId = '';
        Helper::writeLog(static::LOG, 'START');

        //TODO 调用多个command，协作来完成一个完整的流程。
    }
 }
