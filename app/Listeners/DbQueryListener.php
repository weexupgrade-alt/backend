<?php

namespace App\Listeners;

use App\Http\Middleware\RequestMiddleware;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Log;

class DbQueryListener
{
    /**
     * Create the event listener.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     *
     * @param QueryExecuted $event
     * @return void
     */
    public function handle(QueryExecuted $event)
    {
        $sql = str_replace("?", "'%s'", $event->sql);
        if ($event->bindings) {
            $sql = vsprintf($sql, $event->bindings);
        }

        if (strpos($sql, 'information_schema.columns')) {
            return;
        }
        if (strpos($sql, '"audits"')) {
            return;
        }

        RequestMiddleware::$dbExecutionCount++;
        RequestMiddleware::$dbExecutionTime    += $event->time;
        RequestMiddleware::$dbExecutionMaxTime = RequestMiddleware::$dbExecutionMaxTime > $event->time ? RequestMiddleware::$dbExecutionMaxTime : $event->time;

        if (strpos($sql, 'select') !== false) {
            RequestMiddleware::$dbExecutionSelectCount++;
        }
        if (strpos($sql, 'update') !== false) {
            RequestMiddleware::$dbExecutionUpdateCount++;
        }

        // 本地环境,增加sql日志
        if (env('APP_ENV', 'production') == 'local') {
            if (RequestMiddleware::$dbExecutionCount == 1) {
                // 输出一个空行
                Log::channel('db_local')->info("");
            }

            $log = 'N.' . RequestMiddleware::$dbExecutionCount . ' ' . $event->time . 'ms  ' . $sql . "\n";

            Log::channel('db_local')->info($log);
        }
    }
}
