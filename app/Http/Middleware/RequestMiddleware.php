<?php

namespace App\Http\Middleware;

use Closure;
use DB;
use Illuminate\Http\Request;
use Log;
use Throwable;

class RequestMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure                 $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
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
                'route'      => $request->route() ? $request->route()->getName() : '',
                'url'        => $request->fullUrl(),
                'path'       => $request->decodedPath(),
                'method'     => $request->method(),
                'body'       => json_encode($body),
                'ip'         => $request->ip(),
                'time'       => floor((microtime(true) - LARAVEL_START) * 1000),
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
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
                    route varchar(128),
                    url text,
                    path varchar(128),
                    method varchar(16),
                    body json,
                    ip varchar(32),
                    time int,
                    created_at   timestamp(0),
                    updated_at   timestamp(0)
                );
            ");
        }
    }
}
