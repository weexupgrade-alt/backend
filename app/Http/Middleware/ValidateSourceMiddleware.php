<?php

namespace App\Http\Middleware;

use App\Helper;
use App\Http\Controllers\Traits\ResponseJSON;
use App\Services\Internal\Notify\Feishu;
use App\User;
use Auth;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;

// 验证请求来源
class ValidateSourceMiddleware
{
    use ResponseJSON;

    // 测试用静态变量
    public static ?int $testReturnValue = null;

    // AES加密秘钥
    public const ENCRYPT_KEY = '99e150aabc154d1d9a8b0115d310cdf1';
    // AES加密方法
    public const ENCRYPT_METHOD = 'aes-256-cbc';
    // 请求有效时限(s)
    public const REQUEST_TIME_LIMIT = 60;

    protected $except = [
        'index',
        'user.dashboard',
        'home.account.confirmed-clause',
        'home.me',
        'home.bar',
        'home.backend-task.active-num',
        'home.backend-task.select-excel-read',
        'home.account.send-email-code',
        'home.account.change-email',
        'home.account.check-email-verify',
        'home.account.send-email-verify',
        'warehouses',
//        'sms.send-sms',

        // 账号登录、登出相关进行排除
        // Host 端
        'admin.dashboard',
        'admin.login',
        'admin.logout',
        'admin.users.login',
        'admin.admin-users.login',

        // Client 端
        'login',
        'logout',
        'register',

        // 子账号登录
        'ram-login',

        // 对外短链接
        'external.short-link',
        'external.truck-delivery-order-detail',
        'external.truck-delivery-order-upload',

        // 以下链接都是以a标签或者form提交后的redirect链接的形式表示，需要排除
        'admin.batch-outbound-orders.print-pick-list',
        'admin.batch-outbound-orders.print-labels',
        'admin.return-plan-entries.print-label',
        'admin.outbound-orders.get-labels',
//        'bulk.outbound-orders.export-sub-boxes',//
        'admin.user-panel.export-invoices-transfer',
        'admin.warehouse-entries.print',
        'home.warehouse-entries.print',
        'home.commodities.print',
//        'home.user-statements.bill.export',//
        'home.commodities.print',
        'home.warehouse-entries.print',
        'home.commodities.print',
        'images-to-pdf',
        'admin.outbound-orders.print-pick-list',
        'admin.outbound-orders.print-subbox-list',
        'admin.warehouse-entries.print',
        'admin.user-panel.export-statements-transfer',
        'return-plan.commodities.print',

        // 批量创建
//        'bulk.commodities.batch-store',
//        'bulk.outbound-orders.batch-store',
//        'bulk.warehouse-entries.batch-store',
        'home.commodities.batch-store',
        'home.outbound-orders.batch-store',
        'home.return-orders.batch-store',
        'home.warehouse-entries.batch-store',
        'return-plan.commodities.batch-store',
        'return-plan.return-plan-entries.batch-store',
        'truck.inbound-orders.batch-store',
        'truck.query-batch-store',

        // 特殊用户导入
        'admin.import-82793-bulk-outbound-orders',
        'admin.import-82793-bulk-warehouse-entries',

        // 支付相关
        'home.online-charge.index',
        'home.online-charge.create',
        'home.online-charge.joinpay-callback',
        'home.online-charge.paypal-callback',
        'home.online-charge.joinpay-callback-bank',
        'home.online-charge.search',

        // 队列相关
        'horizon.jobs-batches.index',
        'horizon.jobs-batches.retry',
        'horizon.jobs-batches.show',
        'horizon.completed-jobs.index',
        'horizon.failed-jobs.index',
        'horizon.failed-jobs.show',
        'horizon.pending-jobs.index',
        'horizon.retry-jobs.show',
        'horizon.silenced-jobs.index',
        'horizon.jobs.show',
        'horizon.masters.index',
        'horizon.jobs-metrics.index',
        'horizon.jobs-metrics.show',
        'horizon.queues-metrics.index',
        'horizon.queues-metrics.show',
        'horizon.monitoring.index',
        'horizon.monitoring.store',
        'horizon.monitoring-tag.paginate',
        'horizon.monitoring-tag.destroy',
        'horizon.stats.index',
        'horizon.workload.index',
        'horizon.index',
    ];
    // 白名单，不受限制
    private $whiteList = [];

    // 临时自动放行名单
    private $tempList = [];

    public function handle(Request $request, Closure $next)
    {
        // 未开启来源验证
        if (!config('others.validate_source')) {
            return $next($request);
        }

        $this->tempList = (array)Cache::get('validateSourceRouteTempList');
        $routeName = $request->route()->getName();

        /** @var User|null $user */
        $user = Auth::guard('web')->user();
        if (!$user) {
            /** @var User|null $user */
            $user = \auth('admin')->user();
        }
        $userId = $user ? $user->id : '';


        // header 自定义的请求来源 移动设备也需要签名校验
        // $ziptoSource = $request->header('Zipto-Source') ?? null;
        // 白名单用户、白名单路由、redis 临时放行、导出请求 放行
        if (
            ($user && in_array($user->id, $this->whiteList)) ||
            in_array($routeName, $this->except) ||
            in_array($routeName, $this->tempList) ||
            $request->input('exportExcel') || App::environment() == 'testing'
        ) {
            return $next($request);
        }

        $signature = $request->header('signature') ? $request->header('signature') : $request->input('signature');
        $forbidden = false;
        if ($signature) {
            $timestamp = self::decryptString($signature);
            Helper::writeLog('validate_source', $request->path() . " userid: " . $userId . " signature: " . $signature . " timestamp: " . $timestamp);
            if ($timestamp === false || Carbon::now()->timestamp - $timestamp > self::REQUEST_TIME_LIMIT) {
                $forbidden = true;
            }
        } else {
            // @codingStandardsIgnoreLine
            $msg = '路由未传签名：' . \PHP_EOL . \json_encode([
                'method' => $request->getMethod(),
                'uri' => $request->path(),
                'routeName' => $routeName,
                'userId' => $userId,
                'userAgent' => $request->header('User-Agent'),
            ], JSON_UNESCAPED_SLASHES | \JSON_PRETTY_PRINT);
            Helper::writeLog('validate_source', $msg);
            \App\Services\Internal\Notify\Feishu::sendNotifyText($msg, Feishu::LEVEL_WARN, [
                Feishu::TAG_SIGN,
                Feishu::TAG_AUTH,
                Feishu::TAG_ROUTE,
            ]);
            \array_unshift($this->tempList, $routeName);
            Cache::put('validateSourceRouteTempList', $this->tempList);
            $forbidden = true;
        }
        return $forbidden ? $this->response([], Helper::trans('auth.common.unauthenticated'), 401) : $next($request);
    }

    public function encryptString($value)
    {
        // 生成IV, iv长度固定16
        $ivLength = openssl_cipher_iv_length(self::ENCRYPT_METHOD);
        $iv = openssl_random_pseudo_bytes($ivLength, $isStrong);
        if (false === $iv && false === $isStrong) {
            die('IV generate failed');
        }
        $encrypted = bin2hex(openssl_encrypt($value, self::ENCRYPT_METHOD, self::ENCRYPT_KEY, 1, $iv));
        $iv = bin2hex($iv);
        return json_encode(compact('iv', 'encrypted'), JSON_UNESCAPED_SLASHES);
    }

    public static function decryptString($value)
    {
        // 测试模式下使用预设返回值
        if (self::$testReturnValue !== null) {
            return self::$testReturnValue;
        }

        $payload = json_decode($value, true);
        $iv = hex2bin($payload['iv']);
        return openssl_decrypt(hex2bin($payload['encrypted']), self::ENCRYPT_METHOD, self::ENCRYPT_KEY, 1, $iv);
    }
}
