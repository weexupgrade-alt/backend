<?php

namespace App\Console\Commands;

use App\UserStatement;
use Carbon\Carbon;
use Exception;
use Illuminate\Console\Command;

class ValidateUserStatement extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'validate:user-statement';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '检查近5天流水是否存在漏扣';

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
        $startedAt = Carbon::now()->subDays(5);
        $statements = UserStatement::where('created_at', '>', $startedAt)
            ->orderBy('user_id', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->toArray();

        $res = [];
        foreach ($statements as $key => $statement) {
            if (!isset($res[$statement['user_id']])) {
                $res[$statement['user_id']] = [
                    'started' => $statement['beforeAmount'],
                    'current' => $statement['beforeAmount'],
                    'in' => 0,
                    'out' => 0
                ];

                if ($key != 0) {
                    $statement1 = $statements[$key - 1];
                    $res[$statement1['user_id']]['ended'] = $statement1['afterAmount'];
                }
            }

            if ($key == count($statements) - 1) {
                $res[$statement['user_id']]['ended'] = $statement['afterAmount'];
            }

            $res[$statement['user_id']]['current'] -= $statement['out'];
            $res[$statement['user_id']]['current'] += $statement['in'];
            $res[$statement['user_id']]['in'] += $statement['in'];
            $res[$statement['user_id']]['out'] += $statement['out'];
        }

        foreach ($res as $userId => $item) {
            $diff = round(($item['ended'] - $item['current']), 2);
            if ($diff) {
                $echo = [
                    'user_id' => $userId,
                    'started' => $item['started'],
                    'ended' => $item['ended'],
                    'total_in' => $item['in'],
                    'total_out' => $item['out'],
                    'cal_end' => round($item['current'], 2),
                    'diff' => round(($item['ended'] - $item['current']), 2),
                ];
                // $this->line(json_encode($echo));
                \App\Services\Notify\Feishu::sendNotifyText("ValidateUserStatement: " . json_encode($echo));
            }
        }
    }
}
