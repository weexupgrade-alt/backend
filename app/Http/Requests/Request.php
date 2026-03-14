<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Class Request
 *
 * A.K.A (app/Http/Requests/Request.php)
 *
 * @author  Mahmoud Zalt  <mahmoud@zalt.me>
 */
abstract class Request extends FormRequest
{
    /**
     * The transporter to be "casted" to
     *
     * @var null
     */
    protected $transporter = null;

    /**
     * Overriding this function to modify the any user input before
     * applying the validation rules.
     *
     * @param  array|mixed|null  $keys
     *
     * @return  array
     */
    public function all($keys = null)
    {
        $requestData = parent::all($keys);

        $requestData = $this->mergeUrlParametersWithRequestData($requestData);

        return $requestData;
    }

    /**
     * apply validation rules to the ID's in the URL, since Laravel
     * doesn't validate them by default!
     *
     * Now you can use validation riles like this: `'id' => 'required|integer|exists:items,id'`
     *
     * @param array $requestData
     *
     * @return  array
     */
    private function mergeUrlParametersWithRequestData(array $requestData)
    {
        if (isset($this->urlParameters) && !empty($this->urlParameters)) {
            foreach ($this->urlParameters as $param) {
                $requestData[$param] = $this->route($param);
            }
        }

        return $requestData;
    }

    /**
     * 重写 Laravel 核心的验证触发方法
     */
    public function validateResolved()
    {
        // 如果是命令行执行 route:list 等，直接跳过
        if (app()->runningInConsole() && $this->isRunningRouteList()) {
            return;
        }

        parent::validateResolved();
    }

    /**
     * 判断当前是否正在执行 route:list 命令
     */
    protected function isRunningRouteList(): bool
    {
        return isset($_SERVER['argv']) && in_array('route:list', $_SERVER['argv']);
    }
}
