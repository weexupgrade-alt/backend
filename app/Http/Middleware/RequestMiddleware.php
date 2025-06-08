<?php

namespace App\Http\Middleware;

use Auth;
use Closure;
use DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class RequestMiddleware
{
    public static $dbExecutionTime        = 0;
    public static $dbExecutionCount       = 0;
    public static $dbExecutionSelectCount = 0;
    public static $dbExecutionUpdateCount = 0;
    public static $dbExecutionMaxTime     = 0;

    /**
     * Handle an incoming request.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure                 $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        // 排除子账号登录接口（因为子账号登录接口的主账号id 是经过 hash 的加密字符串）
        if (!preg_match('/^ram\/([^\/]+)\/login$/', $request->path())) {
            // 全局入参验证
            $request->validate([
                'userId' => 'integer|min:80000|max:90000',
                'user_id' => 'integer|min:80000|max:90000',
                'queryUserId' => 'integer|min:80000|max:90000',
                'filter_userid' => 'integer|min:80000|max:90000',
                'categoryId' => 'integer:min:1',
            ]);
        }

        // HEAD 方式的导出请求，直接响应 200， 避免进入控制器中，导致重复执行导出逻辑： https://github.com/zipto/dispatch-service/issues/69
        if ($request->method() === 'HEAD' && $request->input('exportExcel', null)) {
            return response()->json(['message' => 'ok'], 200);
        }

        return $next($request);
    }

    public function terminate(Request $request, $response)
    {
        try {
            $table = "log_request_month_" . date("Ym");

            $this->checkTableExists($table);

            if ($request->file()) {
                $body = '<file>';
            } else {
                $body = $request->all();
            }

            $insertData = [
                'user_id'         => Auth::user() ? Auth::user()->id : 0,
                'route'           => $request->route() ? $request->route()->getName() : '',
                'url'             => $request->fullUrl(),
                'path'            => $request->decodedPath(),
                'method'          => $request->method(),
                'body'            => json_encode($body),
                'ip'              => $request->ip(),
                'time'            => floor((microtime(true) - LARAVEL_START) * 1000),
                'db_all_time'     => floor(self::$dbExecutionTime),
                'db_all_count'    => self::$dbExecutionCount,
                'db_select_count' => self::$dbExecutionSelectCount,
                'db_update_count' => self::$dbExecutionUpdateCount,
                'db_avg_time'     => floor(self::$dbExecutionTime / self::$dbExecutionCount),
                'db_max_time'     => floor(self::$dbExecutionMaxTime),
                'created_at'      => date('Y-m-d H:i:s'),
                'updated_at'      => date('Y-m-d H:i:s'),
            ];

            DB::table($table)->insert($insertData);
        } catch (Throwable $e) {
            Log::error($e->getMessage(), ['exception' => $e]);
        }
    }

    protected function checkTableExists($table)
    {
        $tableExists = DB::selectOne("select to_regclass('{$table}')");

        if ($tableExists->to_regclass === null) {
            DB::statement("
                create table if not exists {$table}(
                    id serial primary key,
                    user_id bigint,
                    route varchar(128),
                    url text,
                    path varchar(128),
                    method varchar(16),
                    body json,
                    ip varchar(32),
                    time int,
                    db_all_time int ,
                    db_all_count int ,
                    db_select_count int ,
                    db_update_count int ,
                    db_avg_time int ,
                    db_max_time int ,
                    created_at   timestamp(0),
                    updated_at   timestamp(0)
                );
            ");
        }
    }
}
