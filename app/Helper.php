<?php

namespace App;

use App\Exceptions\LogicException;
use App\Services\Notify\Feishu;
use Carbon\Carbon;
use Exception;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Zipto\AliyunLogSdk\Client;

class Helper
{
    public static function frontendUrl()
    {
        return trim(env('FRONTEND_URL', config('app.url')), '\\');
    }

    public static function isStaging()
    {
        return env('FRONTEND_URL') == 'https://staging.zipto.cn';
    }

    public static function isAliUser($userId)
    {
        $aliUser = ['82528'];

        if (Helper::isStaging()) {
            $aliUser = ['81115'];
        }

        return in_array($userId, $aliUser);
    }

    // 指定客户不验证出库订单参数，跳过tracking_no和label校验
    /**
     * @deprecated
     */
    public static function isAPIV2PassValidateTrackingAndLabelUser()
    {
        Helper::deprecatedLog('isAPIV2PassValidateTrackingAndLabelUser');
        $userId = 0;
        if (!app()->runningInConsole()) {
            $userId = \Auth::user()->id;
        }

        $shouldUserIds = [82837];
        if (Helper::isStaging()) {
            $shouldUserIds = [81149, 81121];
        }
        return in_array($userId, $shouldUserIds);
    }

    // 指定ERP上传图片转PDF
    public static function isAPIV2ConvertImageToPDFERP($erpName)
    {
        $shouldUsers = [User::ERP_SISHUN];
        return in_array($erpName, $shouldUsers);
    }

    public static function convertProductTypeRangeFormat($path)
    {
        if (strpos($path, '-') !== false) {
            return $path;
        }

        if (strpos($path, '_') === false) {
            return null;
        }

        $pathl = explode('_', $path);

        if (count($pathl) != 2) {
            return null;
        }

        return '(' . $pathl[0] . '-' . $pathl[1];
    }

    public static function ossUrl($originUrl)
    {
        if (empty($originUrl)) {
            return '';
        }
        $originUrl = config('filesystems.disks.oss.domains') . '/' . ltrim($originUrl, '/');
        if (!starts_with($originUrl, 'https://')) {
            $originUrl = str_replace("http", "https", $originUrl);
        }

        return $originUrl;
    }

    /**
     * oss图片水印处理
     *
     * @param string $originUrl
     * @return string
     */
    public static function ossWaterMark($originUrl)
    {
        //获取文件名称

        $info = parse_url($originUrl);
        $path = ltrim($info['path'], '/');
        $url = config('services.zfiles.server_uri_js') . '/v1/label/with-watermark?' . $info['query'] . '&key=' . $path;
        $res = self::curl($url);
        if (!$res) {
            $vars = get_defined_vars();
            self::writeLog('oss_watermark_errors', json_encode($vars));
            return $originUrl;
        }
        return $res;
    }

    public static function getRouteOfAction($action)
    {
        $currentRouteName = \Route::getCurrentRoute()->getName();
        $currentRoutePathArray = explode('.', $currentRouteName);

        //将路由数组的最后一个元素替换
        $currentRoutePathArray[count($currentRoutePathArray) - 1] = $action;

        return implode('.', $currentRoutePathArray);
    }

    public static function roundUp($value, $precision)
    {
        $pow = pow(10, $precision);

        return (ceil($pow * $value) + ceil($pow * $value - ceil($pow * $value))) / $pow;
    }

    public static function appendStr($s, $key, $value, $insertBr, $brCount)
    {
        if (!$value) {
            return $s;
        }

        $br = '';
        if ($value && $insertBr && ($key + 1) % $brCount == 0) {
            $br = '<br>';
        }
        $s[] = $value . '; ' . $br;

        return $s;
    }

    public static function flashMessage($message, $class = 'success')
    {
        request()->session()->flash('message', $message);
        request()->session()->flash('alert-class', $class);
    }

    public static function uploadBase64Image($b64Content, $key)
    {
        $fileContent = $b64Content;
        if (strstr($b64Content, ',')) {
            $fileContent = substr(strstr($b64Content, ','), 1);
        }

        $msg = json_encode([$key, $fileContent]);
        Helper::writeLog('upload-base64-images', $msg);
        return Helper::uploadOss($fileContent, $key, 'image/png', true);
    }

    public static function uploadOss($local_path, $aliyunImg, $type = 'image/png', $isBase64 = false)
    {
        $accessKeyId = config('filesystems.disks.oss.access_key');
        $accessKeySecret = config('filesystems.disks.oss.secret_key');
        $endpoint = config('filesystems.disks.oss.endpoint');
        $bucket = config('filesystems.disks.oss.bucket');

        if (!$isBase64) {
            $local_path = file_get_contents($local_path);
        } else {
            $imgdata = base64_decode($local_path);
            $f = finfo_open();
            $type = finfo_buffer($f, $imgdata, FILEINFO_MIME_TYPE);

            if ($type == 'application/pdf') {
                if (str_contains($aliyunImg, 'label-of-images')) {
                    $aliyunImg = str_replace('label-of-images', 'label-of-pdfs', $aliyunImg);
                }
            }

            $local_path = base64_decode($local_path);
        }

        try {
            $ossClient = new \OSS\OssClient($accessKeyId, $accessKeySecret, $endpoint);
            $options = array(
                \OSS\OssClient::OSS_HEADERS => array(
                    'Cache-Control' => 'no-cache',
                    'Content-Type' => $type
                )
            );

            $ret = $ossClient->putObject($bucket, $aliyunImg, $local_path, $options);
            Helper::writeLog('oss-upload-images', json_encode([$aliyunImg, $ret]));

            return $aliyunImg;
        } catch (\Exception $e) {
            Helper::writeLog('oss-upload-images-error', $e->getMessage());
            throw new LogicException($e->getMessage());
        }
    }


    public static function getIp()
    {
        foreach (['HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED', 'HTTP_X_CLUSTER_CLIENT_IP', 'HTTP_FORWARDED_FOR', 'HTTP_FORWARDED', 'REMOTE_ADDR'] as $key) {
            if (array_key_exists($key, $_SERVER) === true) {
                foreach (explode(',', $_SERVER[$key]) as $ip) {
                    $ip = trim($ip);
                    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                        return $ip;
                    }
                }
            }
        }
    }

    public static function randFloat($min = 0, $max = 1)
    {
        return $min + mt_rand() / mt_getrandmax() * ($max - $min);
    }

    public static function isIntNum($x)
    {
        return (is_numeric($x) ? intval($x) == $x : false);
    }

    public static function divideMonths($start, $end)
    {
        $startMonth = Carbon::parse($start);
        $endMonth = Carbon::parse($end);

        $monthLen = $endMonth->diffInMonths($startMonth->copy());
        $divides = [];
        for ($i = 0; $i <= $monthLen; $i++) {
            if ($i != 0) {
                $currentMonth = $startMonth->copy()->addMonths($i);
            } else {
                $currentMonth = $startMonth->copy();
            }
            $divides[] = [$currentMonth->copy()->startOfMonth(), $currentMonth->copy()->endOfMonth()];
            if ($currentMonth->endOfMonth() == $endMonth->endOfMonth()) {
                break;
            }
        }

        return $divides;
    }

    public static function showMessage($content, $limit = -1)
    {
        if (is_string($content)) {
            $content = json_decode($content, true);
        }

        if (is_object($content)) {
            $content = json_decode(json_encode($content), true);
        }

        $messageTemplateName = $content['template'];
        $messageParams = $content['params'] ?? [];

        $local = \App::getLocale();
        $messageContent = config('message_template.' . $messageTemplateName . '.' . $local);

        foreach ($messageParams as $key => $value) {
            if (is_array($value)) {
                continue;
            }
            $messageContent = str_replace(':' . $key, $value, $messageContent);
        }

        if ($limit > 0) {
            $messageContent = \Illuminate\Support\Str::limit($messageContent, $limit, '...');
        }

        return $messageContent;
    }


    /**
     * 写入日志并上传阿里云
     * @param string $fileName 日志文件名
     * @param mixed $message 日志内容
     * @param string $level 日志等级(info,error,warning,debug)
     * @param int $async 推送阿里云：1-异步 0-实时 -1-不推送
     */
    public static function writeLog($fileName, $message, $level = 'info', int $async = 1)
    {
        if (!in_array($level, ['info', 'error', 'warning', 'debug'])) { //参数校验
            $level = 'info';
        }

        if (!is_string($message)) {
            $message = json_encode($message, JSON_UNESCAPED_UNICODE);
        }

        if (empty($message)) {
            $message = "<blank>";
        }

        $log = new \Monolog\Logger($fileName);
        $log->pushHandler(new \Monolog\Handler\StreamHandler(storage_path("logs/{$fileName}.log"), \Monolog\Logger::INFO, true, 0666));
        $log->addRecord(200, $message);

        if ($async === 0) { // 如果是实时推送
            app('AliLog')->sendOnce($fileName, $message, $level);
        } elseif ($async === 1) { // 异步推送
            app('AliLog')->appendLog($fileName, $message, $level);
        }
    }

    public static function logTest($msg, array $context = [])
    {
        if (App::environment('local', 'develop')) {
            info($msg, $context);
        }
    }

    public static function curl($url, $params = false, $ispost = 0, $https = 0)
    {
        $arguments = get_defined_vars();
        $httpInfo = [];
        $ch = curl_init();

        curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; WOW64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/41.0.2272.118 Safari/537.36');
        curl_setopt($ch, CURLOPT_TIMEOUT, env('CURL_HTTP_REQUEST_TIMEOUT', 60));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);

        if ($https) {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // 对认证证书来源的检查
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false); // 从证书中检查SSL加密算法是否存在
        }

        if ($ispost) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $params);
            curl_setopt($ch, CURLOPT_URL, $url);
        } else {
            if ($params) {
                if (is_array($params)) {
                    $params = http_build_query($params);
                }
                curl_setopt($ch, CURLOPT_URL, $url . '?' . $params);
            } else {
                curl_setopt($ch, CURLOPT_URL, $url);
            }
        }

        $response = curl_exec($ch);

        if ($response === false) {
            self::writeLog('curl_errors', 'error : ' . curl_error($ch) . ', arguments : ' . json_encode($arguments), 'error');
            //echo "cURL Error: " . curl_error($ch);
            return false;
        }
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $httpInfo = array_merge($httpInfo, curl_getinfo($ch));
        curl_close($ch);

        return $response;
    }

    public static function readCsv($fileName)
    {
        $file = fopen($fileName, 'r');
        $index = 0;
        $res = [];
        $keys = [];

        while (($line = fgetcsv($file)) !== false) {
            if ($index == 0) {
                //header
                foreach ($line as $key) {
                    $keys[] = strtolower(str_replace("\xEF\xBB\xBF", '', trim($key)));
                }
            } else {
                $lineItem = [];
                foreach ($line as $index => $value) {
                    $lineItem[$keys[$index]] = $value;
                }

                $res[] = $lineItem;
            }
            $index++;
        }
        fclose($file);

        return $res;
    }

    public static function createUuid()
    {
        $uuid = (string)Str::uuid();
        return $uuid;
    }

    public static function strongPasswordValidations(array $baseRules = null)
    {
        $strongRules = [
            'regex:/[a-z]/',      // must contain at least one lowercase letter
            'regex:/[A-Z]/',      // must contain at least one uppercase letter
            'regex:/[0-9]/',      // must contain at least one digit
            'regex:/[~!@#$%^&*?_-]/', // must contain a special character
        ];
        if (is_null($baseRules)) {
            return $strongRules;
        }
        return array_merge($baseRules, $strongRules);
    }

    /**
     * @param $connection
     * @param $table
     * @param $indexBaseName  string 注意这个只是migrate里面写的基础索引名，和实际生成的索引名不一样
     */
    public static function tableIndexExists($connection, $table, $indexBaseName)
    {
        $sm = $connection->getDoctrineSchemaManager();
        $indexesFound = $sm->listTableIndexes($table->getTable());
        $indexFullName = $table->getTable() . '_' . $indexBaseName . '_index';
        //Helper::writeLog('debug', 'table indexes found | '.json_encode($indexesFound).' | '.$indexFullName);
        if (array_key_exists($indexFullName, $indexesFound)) {
            return true;
        }
        return false;
    }

    public static function exceptionMsg($exception)
    {
        return str_limit($exception, 3000);
    }

    public static function exceptionSimpleMsg(\Exception $e)
    {
        return $e->getMessage() . ' | ' . $e->getCode() . ' | ' . $e->getFile() . ' | ' . $e->getLine();
    }


    /**
     * 设置查询超时时间
     * 注意：只对该函数调用后的查询有效，直到该数据库连接关闭
     * 即如果为 cli 模式，生效至脚本结束。如果为 fpm 模式，生效至请求结束。
     * 单位为毫秒，默认100000 即 100秒
     */
    public static function setPostgresTimeout($timeout = 100000)
    {
        DB::select("SET statement_timeout = $timeout");
    }

    /**
     * 关闭 postgres 超时设置
     */
    public static function closePostgresTimeout()
    {
        self::setPostgresTimeout(0);
    }

    /**
     * 移除字符串中的空格
     * @param $str
     * @return string
     */
    public static function removeBlank($str)
    {
        if (!is_string($str) || empty($str)) {
            return $str;
        }
        return preg_replace('/\s+/', '', $str);
    }

    /*
     * 校验tracking格式是否正确
     * 参考这里： https://github.com/zipto/frontend-app/blob/master/FORMAT.md#%E6%89%AB%E6%8F%8F%E5%87%BA%E5%BA%93
     * @param str $tracking
     * @return bool
     */
    public static function checkTrackingFormat($string)
    {
        // 如果有空格，一定是错误的
        if (strpos($string, ' ') !== false) {
            return false;
        }

        // DHL: PAGM开头
        if (preg_match('/^PAGM/', strtoupper($string))) {
            return true;
        }
        // UPS: 1Z开头，18位
        if (preg_match('/^1Z/', strtoupper($string)) && strlen($string) != 18) {
            return false;
        }
        // USPS/类USPS: 420开头，30位
        if (preg_match('/^420/', $string) && strlen($string) != 30) {
            return false;
        }

        //纯数字的情况，只能是 10位以下，或者 12、15、22、34位
        if (preg_match('/^\d{1,34}$/', $string)) {
            if (strlen($string) <= 10 || strlen($string) == 12 || strlen($string) == 15 || strlen($string) == 22 || strlen($string) == 34) {
                return true;
            } else {
                return false;
            }
        }

        // 不满足以上情况，视为正确
        return true;
    }


    /* @param $str
     * @return bool
     * @author wuhuaji
     * @description 判断字符串是否为json格式
     */
    // @codingStandardsIgnoreLine
    public static function is_json($str)
    {
        return !is_null(json_decode($str));
    }

    public static function getBase64Extension($base64)
    {
        $prefix = strtoupper(substr($base64, 0, 5));
        switch ($prefix) {
            case "IVBOR":
                return "png";
            case "/9J/4":
                return "jpg";
            case "R0LGO":
                return "gif";
            case "AAAAF":
                return "mp4";
            case "JVBER":
                return "pdf";
            case "AAABA":
                return "ico";
            case "UMFYI":
                return "rar";
            case "E1XYD":
                return "rtf";
            case "U1PKC":
                return "txt";
            case "MQOWM":
            case "77U/M":
                return "srt";
            default:
                return '';
        }
    }

    /**
     *
     * 判断长宽高是否合法
     * @return bool
     *
     */
    public static function isDimensionsCorrect($length, $width, $height)
    {
        return $length >= $width && $width >= $height;
    }

    public static function dimensionsCorrect($length, $width, $height)
    {
        $dimensions = [$length, $width, $height];
        rsort($dimensions);
        [$length, $width, $height] = $dimensions;
        return [$length, $width, $height];
    }

    /**
     * 根据传入的仓库id 拿取对应的数据
     * @param array $params ['USD' => 10, 'CAD' => 13]
     * @param string|null $currency
     * @param int|null $warehouseId
     * @return float
     */
    public static function getCurrencyData($params, $currency = null, $warehouseId = null): mixed
    {
        if ($warehouseId) {
            $currency = Warehouse::getCurrencyForWarehouseId($warehouseId);
        }

        if (!in_array($currency, Warehouse::getCurrencyList())) {
            Helper::writeLog('get-currency-data-error', '未查找到币种信息：currency：' . $currency . ' | warehouseId：' . $warehouseId . ' | params：' . json_encode($params));
            throw new LogicException('未查找到对应币种信息!');
        }

        if ($currency == Warehouse::CURRENCY_USD) {
            return $params[Warehouse::CURRENCY_USD];
        } elseif ($currency == Warehouse::CURRENCY_CAD) {
            return $params[Warehouse::CURRENCY_CAD];
        }
        return 0;
    }

    /**
     * 封装尺寸取整
     * https://github.com/zipto/backend-app/issues/1670
     * @param $dimension
     * @return float
     */
    public static function fixDimension($dimension): float
    {
        // 向上取整
        return ceil($dimension);
    }

    /**
     * 对尺寸进行取整
     * https://github.com/zipto/backend-app/issues/1670
     * @param float|null $length 长度
     * @param float|null $width 宽度
     * @param float|null $height 高度
     * @param string|null $scene 调用场景
     * @param object|null $model 模型
     * @return array
     */
    public static function fixAllDimensions($length, $width, $height, $scene = null, $model = null): array
    {
        // 记录旧的数值
        [$oldLength, $oldWidth, $oldHeight] = [$length, $width, $height];
        // 尝试对输入的长宽高进行取整
        $length = static::fixDimension($oldLength);
        $width = static::fixDimension($oldWidth);
        $height = static::fixDimension($oldHeight);
        // 判断数据有变化，记录日志
        if ([$oldLength, $oldWidth, $oldHeight] != [$length, $width, $height]) {
            $log = "old:{$oldLength},{$oldWidth},{$oldHeight};";
            $log .= "new:{$length},{$width},{$height};";
            $log .= "scene:{$scene};";
            // 传递模型的时候，记录模型信息
            if (gettype($model) == 'object') {
                $className = $model::class;
                $log .= "class:{$className};";
                if (isset($model->id)) {
                    $log .= "id:{$model->id};";
                }
                if (isset($model->orderId)) {
                    $log .= "orderId:{$model->orderId};";
                }
            }
            static::writeLog('audit-dimension-fix', $log);
        }
        return [$length, $width, $height];
    }

    /**
     * 飞书推送模版
     * @param $model
     * @return string
     */
    public static function sendNorm($model, string $content)
    {
        $user = '命令行运行';
        $route = '没有路由信息';
        if (!app()->runningInConsole()) {
            $user = auth()->user()->id;
            /** @var Route $route */
            $route = request()->route();
            $route = $route->getName();
        }
        $className = get_class($model);
        return sprintf("用户：{$user} \n路由：{$route} \n模型： {$className} \n%s", $content);
    }

    /**
     * 动态切换读写库DB链接
     * @param bool $isConfigSwitch 是否根据配置切换当前DB链接，默认为false
     * @param bool $returnNewDbInfo 是否返回切换后的DB链接信息
     * @return mixed
     */
    public static function switchReadDatabase($isConfigSwitch = false, $returnNewDbInfo = true): mixed
    {
        $switchStatus = false;
        $msg = "";
        //是否根据配置进行切换
        if ($isConfigSwitch) {
            //检查是否有配置
            $config = config("database.master_slave_connection", []);
            $switchRead = false;
            if (isset($config['enabled']) && $config['enabled'] === true) {
                $default = $config['default'];
                $connections = config("database.connections");
                if (isset($connections[$default])) {
                    $switchRead = $default;
                }
            }

            //有开启切换默认DB链接
            if ($switchRead !== false) {
                DB::setDefaultConnection($switchRead);
                //断开与给定数据库的连接，并从本地缓存中删除。
                DB::purge();
                //重新链接DB
                DB::reconnect();
                $switchStatus = true;
                $msg = "switch db connection success. connections name:" . $switchRead;
            }
        }
        $return = [
            'switch_status' => $switchStatus,
            'msg' => $msg
        ];

        //是否返回对应DB的信息，方便判断连接到的DB信息
        if ($returnNewDbInfo) {
            //查询DB服务器的IP
            $sql = "select inet_server_addr()";
            $defaultAddr = DB::selectOne($sql);
            $writeAddr = DB::connection("::write")->selectOne($sql);
            $readAddr = DB::connection("::read")->selectOne($sql);
            //查询是主从哪台。f说明是主库，t说明是备库
            $sql = "select pg_is_in_recovery()";
            $defaultRecovery = DB::selectOne($sql);
            $writeRecovery = DB::connection("::write")->selectOne($sql);
            $readRecovery = DB::connection("::read")->selectOne($sql);
            return array_merge($return, [
                'server_addr' => [
                    'default_select' => $defaultAddr, //默认查询到的DB服务器IP
                    'write' => $writeAddr, //写数据DB服务器IP
                    'read' => $readAddr,//查询DB服务器IP
                ],
                'is_in_recovery' => [
                    'default_select' => $defaultRecovery,///默认查询到的DB主从哪台
                    'write' => $writeRecovery,//写数据DB主从主从哪台
                    'read' => $readRecovery,//读数据DB主从主从哪台
                ]
            ]);
        }
        return $return;
    }

    /**
     * @desc   将数组的key转换为下划线命名
     * @param  array  $preData
     * @return array
     */
    public static function arrayKeyToSnake(array $preData): array
    {
        $data = [];
        foreach ($preData as $key => $value) {
            $data[snake_case($key)] = $value;
        }
        return $data;
    }

    /**
     * @desc   判断是否为系统生成的参考号2
     * @param  string  $referenceString
     * @param  int  $userId
     * @param  string  $orderType
     * @return bool
     */
    public static function isGeneratedReference2($referenceString, $userId, $orderType)
    {
        $pattern = "/[0-9]{8}_" . $userId . "_" . strtoupper($orderType) . "_[0-9]{1,5}/";
        if (preg_match($pattern, $referenceString, $matches)) {
            return true;
        } else {
            return false;
        }
    }


    public static function deprecatedLog($location)
    {
        // try catch 以防日志有任何错误，不影响业务
        try {
            // 获取调用栈信息
            $trace = debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 5);
            $caller = $trace[1];
            $logData = [
                'location' => $location, // 废弃的位置
                'timestamp' => now(),
                'url' => request()->fullUrl(),
                'method' => request()->method(),
                'is_console' => app()->runningInConsole(), // 是否在命令行、job 中运行
            ];// 调用方信息
            $logData['caller'] = [
                'file' => $caller['file'] ?? '',
                'line' => $caller['line'] ?? '',
                'class' => $caller['class'] ?? '',
                'function' => $caller['function'] ?? '',
                'type' => $caller['type'] ?? '',
                'args' => array_map(function ($arg) {
                    if (is_object($arg)) {
                        return get_class($arg);
                    }
                    if (is_array($arg)) {
                        return json_encode($arg);
                    }
                    return $arg;
                }, $caller['args'] ?? []),
            ];// 调用链路(最多记录3层)
            $logData['trace'] = array_map(function ($t) {
                return [
                    'file' => $t['file'] ?? '',
                    'line' => $t['line'] ?? '',
                    'class' => $t['class'] ?? '',
                    'function' => $t['function'] ?? ''
                ];
            }, array_slice($trace, 1, 3));// 写入日志文件
            Helper::writeLog('deprecated', $logData);
        } catch (Exception $e) {
            Helper::writeLog('deprecated', "deprecatedLog error: " . $e->getMessage() . " | " . $e->getTraceAsString());
            Feishu::sendNotifyText("deprecatedLog error: " . $e->getMessage());
        }
    }
}
