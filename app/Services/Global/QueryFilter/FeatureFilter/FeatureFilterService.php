<?php

namespace App\Services\Global\QueryFilter\FeatureFilter;

use App\Helper;
use App\Http\Controllers\Traits\ResponseJSON;
use App\Services\Business\Inventory\CurrentWarehouse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class FeatureFilterService
{
    use FilterTrait;
    use ResponseJSON;
    use CurrentWarehouse;

    const FILTER_CURRENCY = 'currency';
    const FILTER_WAREHOUSE_ID = 'warehouse_id';
    const FILTER_USER_ID = 'user_id';

    const ACCESS_DENIED_STATUES_CODE = 422;
    const ACCESS_DENIED_CONTEXT = "access denied";

    private array $log;
    public bool $isWriteLog = false;

    public function __construct(protected Request $request)
    {
    }

    /**
     * 获取配置
     * @return array|array[]
     */
    private function config()
    {
        $defaultConfig = [];
        return array_merge($defaultConfig, (new Config())->value());
    }

    private function writeLog(): void
    {
        Helper::writeLog("feature_filter", implode("|", $this->log));
    }

    /**
     * 判断登录的为host或admin,跳转回首页
     * @return string
     */
    private function getRedirect(): string
    {
        $redirect = "user.dashboard";
        if (Auth::guard('admin')->check()) {
            $redirect = "admin.dashboard";
        }
        return $redirect;
    }

    /**
     * response 跳转回首页的data值
     * @param string $redirect
     * @param string $err
     * @return array
     */
    private function getResponseData(string $redirect, string $err = 'denied'): array
    {
        $route = $this->request->route();
        $routeName = "";
        if ($route instanceof \Illuminate\Routing\Route) {
            $routeName = $route->getName();
        }
        return ['redirect' => $redirect, 'err' => 'denied', 'route' => $routeName];
    }

    /**
     * 按照给定参数匹配当前请求URL是否符合，不符合则返回对应response
     * @param array|\Closure $reject
     * @param array|\Closure $allow
     * @param Response|null $response
     * @return bool|\Illuminate\Http\JsonResponse
     */
    private function accessible(array|\Closure $reject = [], array|\Closure $allow = [], Response $response = null): \Illuminate\Http\JsonResponse|bool
    {
        $this->log[] = "accessible,uri:" . $this->request->getUri();
        $status = $response?->getStatusCode() ?? self::ACCESS_DENIED_STATUES_CODE;
        $content = $response?->getContent() ?? self::ACCESS_DENIED_CONTEXT;
        $redirect = $this->getRedirect();
        if (empty($reject) && empty($allow)) {
            return true;
        } elseif (!empty($reject)) {
            if (is_array($reject)) {
                foreach ($reject as $except) {
                    if ($except !== '/') {
                        $except = trim($except, '/');
                    }

                    if ($this->request->fullUrlIs($except) || $this->request->is($except)) {
                        $this->log[] = "accessible,fullUrlIs||is,reject,except:$except";
                        return $this->response($this->getResponseData($redirect), $content, $status);
                    }
                }
            } else {
                if ($reject->call($this)) {
                    $this->log[] = "accessible,Closure,reject";
                    return $this->response($this->getResponseData($redirect), $content, $status);
                }
            }
        } else {
            if (is_array($allow)) {
                foreach ($allow as $except) {
                    if ($except !== '/') {
                        $except = trim($except, '/');
                    }

                    if (!($this->request->fullUrlIs($except) || $this->request->is($except))) {
                        $this->log[] = "accessible,fullUrlIs||is,reject,allow:$except";
                        return $this->response($this->getResponseData($redirect), $content, $status);
                    }
                }
            } else {
                if (!$allow->call($this)) {
                    $this->log[] = "accessible,Closure,allow";
                    return $this->response($this->getResponseData($redirect), $content, $status);
                }
            }
        }
        return true;
    }

    /**
     * 解析和执行配置的过滤器
     * @param $filterConfig
     * @return bool|mixed
     */
    private function resolveFilter($filterConfig)
    {
        $filters = $filterConfig['filter'] ?? [];
        $return = false;
        foreach ($filters as $filter) {
            if (is_array($filter)) {
                foreach ($filter as $key => $val) {
                    $valAry = is_array($val) ? $val : [$val];
                    switch ($key) {
                        case self::FILTER_CURRENCY:
                            $return = $this->filterCurrency($valAry);
                            break;
                        case self::FILTER_WAREHOUSE_ID:
                            $return = $this->filterWarehouseId($valAry);
                            break;
                        case self::FILTER_USER_ID:
                            $return = $this->filterUserId($valAry);
                            break;
                    }
                    if (!$return) {
                        break 2;
                    }
                    $this->log[] = "filter:{$key},params:" . json_encode($valAry, JSON_UNESCAPED_UNICODE) . ",return:" . var_export($return, true);
                }
            } elseif ($filter instanceof \Closure) {
                $return = $filter->call($this);
                if (!$return) {
                    break;
                }
                $this->log[] = "filter:Closure,return:" . var_export($return, true);
            }
        }
        return $return;
    }

    /**
     * 解析配置和执行对应的行为
     * @param $accessibleConfig
     * @return bool|\Illuminate\Http\JsonResponse
     */
    private function resolveAccessible($accessibleConfig)
    {
        $accessible = $accessibleConfig['accessible'] ?? [];
        $responses = $accessibleConfig['response'] ?? [];
        $response = new Response($responses['message'] ?? self::ACCESS_DENIED_CONTEXT, $responses['code'] ?? self::ACCESS_DENIED_STATUES_CODE);
        $reject = $accessible['route']['reject'] ?? null;
        $allow = $accessible['route']['allow'] ?? null;
        $return = $this->accessible($reject, $allow, $response);
        if ($return !== true) {
            $this->isWriteLog = true;
            return $return;
        }
        return true;
    }

    /**
     * 解析入口。执行配置的对应过滤和行为。
     * @parent bool $writeLog 是否记录日志
     * @return bool|\Illuminate\Http\JsonResponse
     */
    public function resolve()
    {
        $config = $this->config();
        $this->log[] = "resolve:config:" . json_encode($config, JSON_UNESCAPED_UNICODE);
        foreach ($config as $val) {
            //加载过滤规则
            $filterRet = $this->resolveFilter($val);
            if ($filterRet) {
                //加载对应行为，并返回对应response错误
                return $this->resolveAccessible($val);
            }
        }
        return true;
    }

    public function __destruct()
    {
        if ($this->isWriteLog) {
            $this->writeLog();
        }
    }
}
