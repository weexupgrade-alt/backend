<?php

namespace App;

use App\Exceptions\ApiV3Exception;
use App\Exceptions\LogicException;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Exception;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use OSS\Credentials\StaticCredentialsProvider;
use OSS\OssClient;

class Helper
{
    public const REDIS_KEY_PREFIX = 'backend_app:';

    public static function frontendUrl()
    {
        return trim(env('FRONTEND_URL', config('app.url')), '\\');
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

    /**
     * @desc 转换相对路径为oss路径
     * @param string|null $originUrl
     * @return string|null
     */
    public static function ossUrl(?string $originUrl): ?string
    {
        if (empty($originUrl)) {
            return $originUrl;
        }

        $configDomains = config('filesystems.disks.oss.domains');
        $domain = parse_url($configDomains, PHP_URL_SCHEME) . '://' . parse_url($configDomains, PHP_URL_HOST);
        $originUrl = $domain . '/' . ltrim($originUrl, '/');

        if (!str_starts_with($originUrl, 'https://')) {
            $originUrl = str_replace("http", "https", $originUrl);
        }

        return $originUrl;
    }

    /**
     * @desc 转换oss路径为相对路径
     * @param string|null $originUrl
     * @return string|null
     */
    public static function ossPath(?string $originUrl): ?string
    {
        // 兼容处理null值以及空值
        if (empty($originUrl)) {
            return $originUrl;
        }
        // 定义当前环境允许的oss域名 标准化处理配置文件中的oss域名
        $configDomains = config('filesystems.disks.oss.domains');
        $acceptDomains = [parse_url($configDomains, PHP_URL_SCHEME) . '://' . parse_url($configDomains, PHP_URL_HOST)];
        // 判断是否为http开头
        if (starts_with($originUrl, 'http')) {
            $domain = parse_url($originUrl, PHP_URL_SCHEME) . '://' . parse_url($originUrl, PHP_URL_HOST);
            if (in_array($domain, $acceptDomains)) {
                // 解析url，去除域名部分
                $originUrl = ltrim(str_replace($domain, '', $originUrl), '/');
            } else {
                // @codingStandardsIgnoreLine
                Feishu::sendNotifyText('非法的oss域名: ' . $originUrl . ' /n ' . json_encode(debug_backtrace()), Feishu::LEVEL_WARN, [Feishu::TAG_OSS_PATH]);
                return $originUrl;
            }
        } else {
            // 去掉前面的/
            $originUrl = ltrim($originUrl, '/');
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
        $region = config('filesystems.disks.oss.region');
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
            $ossClient = new \OSS\OssClient([
                "provider" => new StaticCredentialsProvider($accessKeyId, $accessKeySecret),
                "endpoint" => $endpoint,
                "signatureVersion" => OssClient::OSS_SIGNATURE_VERSION_V4,
                "region" => $region
            ]);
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
            throw new ApiV3Exception($e->getMessage());
        }
    }

    /**
     * 重命名 OSS 中的文件并返回新的文件 URL
     *
     * @param string $originUrl 原始文件 URL 「相对路径」
     * @param string $newUrl 新的文件 URL 「相对路径」
     * @return string 新的文件 URL
     * @throws ApiV3Exception
     */
    public static function renameOssFile($originUrl, $newUrl)
    {
        if (empty($originUrl) || empty($newUrl)) {
            return '';
        }

        // 获取 OSS 配置
        $accessKeyId = config('filesystems.disks.oss.access_key');
        $accessKeySecret = config('filesystems.disks.oss.secret_key');
        $endpoint = config('filesystems.disks.oss.endpoint');
        $region = config('filesystems.disks.oss.region');
        $bucket = config('filesystems.disks.oss.bucket');

        try {
            // 创建 OSS 客户端
            $ossClient = new \OSS\OssClient([
                "provider" => new StaticCredentialsProvider($accessKeyId, $accessKeySecret),
                "endpoint" => $endpoint,
                "signatureVersion" => OssClient::OSS_SIGNATURE_VERSION_V4,
                "region" => $region
            ]);

            // 复制文件到新路径
            $ossClient->copyObject($bucket, $originUrl, $bucket, $newUrl);

            // 删除原文件
            $ossClient->deleteObject($bucket, $originUrl);

            // 将新路径转换为 URL 并返回
            return $newUrl;
        } catch (\Exception $e) {
            Helper::writeLog('oss-upload-images-error', $e->getMessage());
            throw new ApiV3Exception($e->getMessage());
        }
    }

    /**
     * 删除 OSS 中的文件
     *
     * @param string $url 文件 URL 「相对路径」
     * @throws ApiV3Exception
     */
    public static function deleteOssFile($url)
    {
        if (empty($url)) {
            return;
        }

        // 获取 OSS 配置
        $accessKeyId = config('filesystems.disks.oss.access_key');
        $accessKeySecret = config('filesystems.disks.oss.secret_key');
        $endpoint = config('filesystems.disks.oss.endpoint');
        $region = config('filesystems.disks.oss.region');
        $bucket = config('filesystems.disks.oss.bucket');

        try {
            // 创建 OSS 客户端
            $ossClient = new \OSS\OssClient([
                "provider" => new StaticCredentialsProvider($accessKeyId, $accessKeySecret),
                "endpoint" => $endpoint,
                "signatureVersion" => OssClient::OSS_SIGNATURE_VERSION_V4,
                "region" => $region
            ]);

            // 删除原文件
            $ossClient->deleteObject($bucket, $url);
        } catch (\Exception $e) {
            Helper::writeLog('oss-upload-images-error', $e->getMessage());
            throw new ApiV3Exception($e->getMessage());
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

    public static function isIntNum($x)
    {
        return (is_numeric($x) ? intval($x) == $x : false);
    }

    public static function showMessage($template, $content, $limit = -1)
    {
        $local = \App::getLocale();
        $messageContent = config('message_template.' . $template . '.' . $local);

        foreach ($content as $key => $value) {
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
        if (strpos($base64, 'data:') === 0) {
            $base64 = substr($base64, strpos($base64, ',') + 1);
        }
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
            case "UESDB":
            case "UEsDB":
                return "xlsx";
            case "TVFtZ":
            case "TVFTZ":
                return "xls";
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
            // @codingStandardsIgnoreLine
            Helper::writeLog('get-currency-data-error', '未查找到币种信息：currency：' . $currency . ' | warehouseId：' . $warehouseId . ' | params：' . json_encode($params));
            throw new LogicException(Helper::trans('helper.get-currency-data.currency-not-found'));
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
        // @codingStandardsIgnoreStart
        $user = '命令行运行';
        $route = '没有路由信息';
        // @codingStandardsIgnoreEnd
        if (!app()->runningInConsole()) {
            $user = auth()->user()->id;
            /** @var Route $route */
            $route = request()->route();
            $route = $route->getName();
        }
        $className = get_class($model);
        // @codingStandardsIgnoreLine
        return sprintf("用户：{$user} \n路由：{$route} \n模型： {$className} \n%s", $content);
    }

    /**
     * 动态切换读写库DB链接
     * @param bool $isConfigSwitch 是否根据配置切换当前DB链接，默认为false
     * @param bool $returnNewDbInfo 是否返回切换后的DB链接信息
     * @return mixed
     */
    public static function switchReadDatabase($isConfigSwitch = false, $returnNewDbInfo = false): mixed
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
     * @param array $preData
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
     * @desc 将数组的key转换为下划线命名(多维数组-递归所有级)
     * @param array $preData
     * @return array
     */
    public static function arrayKeyToSnakeMulti(array $preData): array
    {
        $data = [];
        foreach ($preData as $key => $value) {
            $newKey = Str::snake($key); // key 转 snake_case
            if (is_array($value)) {
                $data[$newKey] = self::arrayKeyToSnakeMulti($value); // 递归自己
            } else {
                $data[$newKey] = $value;
            }
        }
        return $data;
    }

    /**
     * @desc   判断是否为系统生成的参考号2
     * @param string $referenceString
     * @param int $userId
     * @param string $orderType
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

    /**
     * 记录当前请求的批次uuid和登录用户和角色到tags里，方便关联分析串联审计日志
     * @return array
     */
    public static function getCurrentRequestUUidAndUserAndRoleName(): array
    {
        $uuidRequestUuidKey = 'app.audit_tags_requests';
        if (app()->runningInConsole()) {
            //终端时key值加上pid来区分，防止混乱
            $uuidRequestUuidKey = $uuidRequestUuidKey . (function_exists('posix_getpid') ? posix_getpid() : getmypid());
        }
        $tagsRequests = config($uuidRequestUuidKey);
        if (!$tagsRequests) {
            $uuid = request()->header('z-request-id');
            if (!$uuid) {
                //uuid方法生成包含小写字母（a-f）、数字（0-9）和连字符（-）。通过upper转成大写
                $uuid = Str::upper(\Illuminate\Support\Str::uuid()->toString());
            }
            config([$uuidRequestUuidKey => [
                'uuid' => $uuid,
            ]]);
            $tagsRequests = config($uuidRequestUuidKey);
        }
        // 判断是否是命令行、job中运行
        if (app()->runningInConsole()) {
            $userName = $tagsRequests['user_name'] ?? '';
            $roleName = $tagsRequests['role_name'] ?? '';
        } else {
            $userName = Auth::user() ? (Auth::user()->username ?? Auth::user()->name) : '';
            $roleName = Auth::user()?->role?->name;
        }
        $tagsRequests['user_name'] = $userName;
        $tagsRequests['role_name'] = $roleName;
        return $tagsRequests;
    }

    /**
     * 结合 getCurrentRequestUUidAndUserAndRoleName 方法配合使用。此方法为重新设置当前请求的批次uuid和登录用户和角色到tags里
     * @param array $data
     * @param $isForce
     * @return array
     */
    public static function setCurrentRequestUUidAndUserAndRoleName(array|null $data, bool $isForce = false): array|null
    {
        $uuidRequestUuidKey = 'app.audit_tags_requests';
        if (app()->runningInConsole()) {
            //终端时key值加上pid来区分，防止混乱
            $uuidRequestUuidKey = $uuidRequestUuidKey . (function_exists('posix_getpid') ? posix_getpid() : getmypid());
        }
        $tagsRequests = config($uuidRequestUuidKey);
        $userName = '';
        if (isset($data['user_name'])) {
            $userName = $data['user_name'];
        } else {
            $userName = Auth::user() ? (Auth::user()->username ?? Auth::user()->name) : '';
        }
        $roleName = '';
        if (isset($data['role_name'])) {
            $roleName = $data['role_name'];
        } else {
            $roleName = Auth::user()?->role?->name ?? '';
        }
        if ((!$tagsRequests || $isForce) && isset($data['uuid'])) {
            $setVals = [$uuidRequestUuidKey => [
                'uuid' => $data['uuid'],
                'user_name' => $userName,
                'role_name' => $roleName,
            ]];
            config($setVals);
            $tagsRequests = config($uuidRequestUuidKey);
        }
        return $tagsRequests;
    }

    /**
     * 获取体积重量
     * @param mixed $volume
     * @param mixed $volumeWeightParameter
     * @return float|null
     */
    public static function getVolumeWeight($volume, $volumeWeightParameter)
    {
        if (is_null($volumeWeightParameter)) {
            return null;
        }

        return round($volume / $volumeWeightParameter, 2) * 1000;
    }

    /**
     * 记录artisan命令日志
     * @throws Exception
     */
    public static function artisanCommandLog(string $command, string $startTime = null)
    {
        $threshold = 500;
        try {
            Redis::connection()->client()->ping();
            if (!$startTime) {
                $startTime = microtime(true); // 防止未取到起始时间，兜底...
            }
            $executionTime = microtime(true) - $startTime;
            // 每次记录命令时，同时递增全局计数器
            $globalCountKey = Helper::REDIS_KEY_PREFIX . 'artisan_stats_global_count';
            // 检查有没有
            $globalCount = Redis::connection()->client()->incr($globalCountKey);
            // 使用 Redis 哈希存储统计数据，键名为 artisan_stats:{command}
            $statsKey = Helper::REDIS_KEY_PREFIX . "artisan_stats:{$command}";
            // 原子性设置批次开始时间（只在首次写入）
            Redis::connection()->client()->hsetnx($statsKey, 'batch_start_time', microtime(true));
            Redis::connection()->client()->hincrby($statsKey, 'count', 1);
            Redis::connection()->client()->hincrbyfloat($statsKey, 'total_time', $executionTime);

            // 原子性更新 min_time 和 max_time
            $updateMinScript = <<<LUA
local key = KEYS[1]
local executionTime = tonumber(ARGV[1])
local currentMin = redis.call('HGET', key, 'min_time')
if currentMin == false or executionTime < tonumber(currentMin) then
    redis.call('HSET', key, 'min_time', executionTime)
end
return 1
LUA;

            $updateMaxScript = <<<LUA
local key = KEYS[1]
local executionTime = tonumber(ARGV[1])
local currentMax = redis.call('HGET', key, 'max_time')
if currentMax == false or executionTime > tonumber(currentMax) then
    redis.call('HSET', key, 'max_time', executionTime)
end
return 1
LUA;

            Redis::connection()->client()->eval($updateMinScript, 1, $statsKey, $executionTime);
            Redis::connection()->client()->eval($updateMaxScript, 1, $statsKey, $executionTime);
            // 累计执行次数达到预设阈值时，聚合所有命令的统计数据并发送卡片消息
            if ($globalCount >= $threshold) {
                // 获取总共 count 次命令执行的累计次数
                $count = 0;
                $cursor = 0;
                $statsKeys = [];
                do {
                    $result = Redis::connection()->client()->scan($cursor, ['MATCH' => Helper::REDIS_KEY_PREFIX . 'artisan_stats:*', 'COUNT' => $threshold]);
                    if (!is_array($result) || count($result) !== 2 || !is_array($result[1])) {
                        break;
                    }
                    $cursor = $result[0];
                    $keys = $result[1];
                    $statsKeys = array_merge($statsKeys, $keys);
                    foreach ($keys as $key) {
                        $cmdCount = Redis::connection()->client()->hget($key, 'count');
                        $count += (int)$cmdCount;
                        if ($count >= $threshold) {
                            break 2; // 直接跳出两层循环
                        }
                    }
                } while ($cursor != 0);
                $rows = [];
                $overallCount = 0;
                $overallBatchStartTime = null;
                $currentTime = microtime(true); // 飞书推送时刻

                foreach ($statsKeys as $key) {
                    $cmdName = str_replace(Helper::REDIS_KEY_PREFIX . "artisan_stats:", "", $key);
                    $stats = Redis::connection()->client()->hgetall($key);

                    $cmdCount = (int)($stats['count'] ?? 0);
                    $cmdTotalTime = (float)($stats['total_time'] ?? 0);
                    $cmdMinTime = (float)($stats['min_time'] ?? 0);
                    $cmdMaxTime = (float)($stats['max_time'] ?? 0);
                    $cmdAvgTime = $cmdCount > 0 ? $cmdTotalTime / $cmdCount : 0;

                    $overallCount += $cmdCount;
                    $cmdBatchStartTime = (float)($stats['batch_start_time'] ?? $currentTime);
                    if ($overallBatchStartTime === null || $cmdBatchStartTime < $overallBatchStartTime) {
                        $overallBatchStartTime = $cmdBatchStartTime;
                    }

                    $rows[] = [
                        "command"      => $cmdName,
                        "count"        => $cmdCount,
                        "total_time"   => $cmdTotalTime,
                        "min_time"     => $cmdMinTime,
                        "max_time"     => $cmdMaxTime,
                        "average_time" => $cmdAvgTime
                    ];
                }
                if ($overallCount < $threshold) { // 最低 500推送兜底
                    return;
                }

                $countColumn = array_column($rows, 'count');
                array_multisort($countColumn, SORT_DESC, $rows);

                $startStr = date("Y-m-d H:i:s", (int)$overallBatchStartTime);
                $endStr = date("Y-m-d H:i:s", (int)$currentTime);

                $messageRows = array_map(function ($row) {
                    return sprintf(
                        "| %-50s | %-5d | %-8.2f | %-6.2f | %-6.2f | %-6.2f |",
                        $row['command'],
                        $row['count'],
                        $row['total_time'],
                        $row['min_time'],
                        $row['max_time'],
                        $row['average_time']
                    );
                }, $rows);

                // @codingStandardsIgnoreLine
                $message = "自 「{$startStr}」 开始，至 「{$endStr}」 结束，共统计 **{$overallCount}** 次 artisan 命令执行，统计信息如下：\n\n";
                $message .= "| CMD | COUNT | TOTAL(s) | MIN(s) | MAX(s) | AVG(s) |\n";
                $message .= "| -------------------------------------------------- | ---- | -------- | ------ | ------ | ------ |\n";
                $message .= implode("\n", $messageRows);

                if (!empty($statsKeys)) {
                    Redis::connection()->client()->del(...$statsKeys);
                }
                Redis::connection()->client()->del($globalCountKey);
                Feishu::sendNotifyText($message, Feishu::LEVEL_INFO, [Feishu::TAG_STORAGE]);
            }
        } catch (\Exception $e) {
            Helper::writeLog('artisan_command_log_error', json_encode([
                'error' => $e->getMessage(),
                'file'  => $e->getFile(),
                'line'  => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]));
        }
    }

    /**
     * @param $pagination
     * @return array
     * 自定义分页参数
     */
    public static function simplePaginateResponse($pagination): array
    {
        return [
            'data' => [
                'current_page' => $pagination->currentPage(),
                'data'         => $pagination->items(),
                'from'         => $pagination->firstItem() ?? 0,
                'last_page'    => $pagination->lastPage(),
                'per_page'     => $pagination->perPage(),
                'to'           => $pagination->lastItem() ?? 0,
                'total'        => $pagination->total(),
            ]
        ];
    }

    /**
     * 封装翻译方法
     * 用于记录缺失和空白的翻译
     * @param string $key
     * @param array $replace
     * @param string|null $locale
     * @param bool $fallback
     */
    public static function trans(string $key, array $replace = [], string $locale = null, bool $fallback = true)
    {
        $locale = $locale ?: app()->getLocale();
        if (!Lang::hasForLocale($key, $locale)) {
            self::writeLog("lang_debug", "{$key} for {$locale} not exists");
        }

        $lang = Lang::get($key, $replace, $locale, $fallback);
        return $lang;
    }

    /**
     * 封装复数翻译方法
     * 用于记录缺失和空白的翻译
     * 没有采用驼峰命名法，是为了兼容系统方法和 i18n-ally 的识别
     * @param string $key
     * @param \Countable|int|array $number
     * @param array $replace
     * @param string|null $locale
     */
    // @codingStandardsIgnoreLine
    public static function trans_choice(string $key, \Countable|int|array $number, array $replace = [], string $locale = null)
    {
        $locale = $locale ?: Lang::getLocale();

        if (!Lang::hasForLocale($key, $locale)) {
            self::writeLog("lang_debug", "{$key} for {$locale} not exists");
        }

        $lang =  Lang::choice($key, $number, $replace, $locale);
        return $lang;
    }

    /**
     * 生成未来时间点
     * @param string $date 未来时间 Y-m-d
     * @param string $name 名称
     * @param array $notificationTimes 通知时间点, 单位天
     * @param string $timeZone 时区 默认 Asia/Shanghai
     * @return Carbon 未来时间点 carbon 实例
     */
    public static function generateFutureTiming(string $date, string $name, array $notificationTimes = ['30', '7', '1'], string $timeZone = 'Asia/Shanghai')
    {
        // 返回时间跟随系统时区
        $futureDate = Carbon::parse($date)->startOfDay();

        // 比较时间转换为相同时区
        $now = Carbon::now()->setTimezone($timeZone);
        $startOfDay = $now->copy()->startOfDay();
        $futureDateForComparison = $futureDate->copy()->setTimezone($timeZone);

        // 已经过去的时间，直接返回
        if ($futureDateForComparison->lte($now)) {
            return $futureDate;
        }

        // 检查是否在工作时间内
        $isWorkTime = $now->hour >= 10 && $now->hour <= 20;

        // 生成通知消息和缓存键
        $notifyMessage = "{$name} 生效时间：北京时间 {$futureDate->format('Y-m-d H:i:s')}，距离生效还有";
        $notifyLevel = Feishu::LEVEL_CRITICAL;
        $cacheKey = self::REDIS_KEY_PREFIX . '-future_timing:' . md5("{$name}:{$date}");

        // 检查当天是否已通知或不在工作时间内
        if (Cache::has($cacheKey) || !$isWorkTime) {
            return $futureDate;
        }

        $diff = $futureDateForComparison->diffInDays($startOfDay);
        if (in_array($diff, $notificationTimes)) {
            // @codingStandardsIgnoreLine
            $notifyMessage .= " {$diff} 天，请确认生效逻辑及时间是否正确！";
            Feishu::sendNotifyText("{$notifyMessage}", $notifyLevel);
            Cache::put($cacheKey, 1, 86400);
        }

        return $futureDate;
    }

    /**
     * 格式化 tracking
     * @param string $tracking 原始 tracking
     * @return array [originalTrackingNo => 原始 tracking, formatedTrackingNo => 格式化后 tracking, result => 是否通过校验, extra => 格式化后的附加 tracking]
     */
    public static function formatTracking(string $tracking): array
    {
        $query = strtoupper(trim($tracking));
        $result = false;

        $returnArr = [
            'originalTrackingNo' => $tracking,
            'formatedTrackingNo' => $query,
            'result' => $result,
        ];

        // UPS: 1Z开头，18位
        if (str_starts_with($query, '1Z') && strlen($query) === 18) {
            $returnArr['formatedTrackingNo'] = $query;
            $returnArr['result'] = true;
            return $returnArr;
        }

        // USPS/类USPS: 420开头，30位，截取后22位
        if (str_starts_with($query, '420') && strlen($query) === 30) {
            $returnArr['formatedTrackingNo'] = substr($query, 8);
            $returnArr['result'] = true;
            return $returnArr;
        }

        // USPS/类USPS: 420开头，34位，截取后22位
        if (str_starts_with($query, '420') && strlen($query) === 34) {
            $returnArr['formatedTrackingNo'] = substr($query, 8);
            $returnArr['extra'] = substr($query, 12);
            $returnArr['result'] = true;
            return $returnArr;
        }

        // FedEx: 34位截后12位，
        if (preg_match('/^\d+$/', $query) && strlen($query) === 34) {
            $returnArr['formatedTrackingNo'] = substr($query, 22);
            $returnArr['extra'] = substr($query, 11, 12);
            $returnArr['result'] = true;
            return $returnArr;
        }

        // FedEx: 22位长截后15位
        if (preg_match('/^\d+$/', $query) && strlen($query) === 22) {
            $returnArr['formatedTrackingNo'] = substr($query, 7);
            $returnArr['result'] = true;
            return $returnArr;
        }

        // FedEx: 12位长纯数字
        if (preg_match('/^\d+$/', $query) && strlen($query) === 12) {
            $returnArr['formatedTrackingNo'] = $query;
            $returnArr['result'] = true;
            return $returnArr;
        }

        // 卡车公司: 纯数字，长度不定，多为10位以内
        if (preg_match('/^\d+$/', $query) && strlen($query) <= 10) {
            $result = true;
        }

        // TBA开头且长度15位
        if (str_starts_with($query, 'TBA') && strlen($query) === 15) {
            $result = true;
        }

        // TBC开头且长度15位
        if (str_starts_with($query, 'TBC') && strlen($query) === 15) {
            $result = true;
        }

        // POST_CAD: 16位长纯数字
        if (preg_match('/^\d+$/', $query) && strlen($query) === 16) {
            $returnArr['formatedTrackingNo'] = $query;
            $returnArr['result'] = true;
            return $returnArr;
        }

        // UNIUNI: UUS55K2350256004755
        if (str_starts_with($query, 'UUS') && strlen($query) === 19) {
            $result = true;
        }

        // CANADA POST 2VRM203400864976346684700000, 2GJC825400864988692181000000, 2JJV010400864993525281000000 2PPJ020400864924467584300000
        // 28 位 扫中间的部分,第7位开始截取保留 16
        if (preg_match('/^2[A-Z]{3}/', $query) && strlen($query) === 28) {
            $returnArr['formatedTrackingNo'] = substr($query, 7, 16);
            $returnArr['result'] = true;
            return $returnArr;
        }

        // Purolator： KRO005329941, FZX003837796
        if (preg_match('/^[A-Z]{3}\d+$/', $query)) {
            $result = true;
        }

        // 用户自定义前缀列表（保留原有注释）
        $customPrefixes = [
            'PAGM', // DHL PAGM: PAGM202504300477R489
            'O',    // O 开头的出库单号: O8430225062000001
            'R',    // R 开头的退件单单号: R810002505200002
            'D',    // D OnTrac： D10016364651010

            // ITL
            'CA', // ITL: CA25042402
            'AZ', // ITL: AZN2290482
            'CS', // ITL: CS575185317
            'PU', // ITL: PU918241111358
            '00', // ITL: 00001953210080033458
            '11', // ITL: 11132289141768229
            '13', // ITL: 139237V255655759
            '20', // ITL: 208325V245161299
            '26', // ITL: 266188918
            '29', // ITL: 2958683414
            '31', // ITL: 310765569
            '34', // ITL: 34258592
            '36', // ITL: 36558152
            '37', // ITL: 379080671
            '52', // ITL: 52588045
            '57', // ITL: 57563075
            '83', // ITL: 83566410

            '40', // CANADA POST 4008649763466847

            // 其他
            'NC', // NC24112201
            'TX', // TX25041401
            'MX', // MX25041401

            // 其他
            'OV', // OV90714188
            'GF', // GOFO EXPRESS Standard: GF6039042256308
            'YW', // YANWEN Express Standard: YWIND010008579577
            'CB', // USPS: CB167749805US
            'LM', // USPS: LM326698123US
            'CR', // CRXL25486298
            'JY', // UNIUNI: JY25CA00U002114711
            'SPX', // SPX: SPXMKE113700242919
        ];

        foreach ($customPrefixes as $prefix) {
            if (str_starts_with($query, $prefix)) {
                $result = true;
                break;
            }
        }

        $returnArr['result'] = $result;

        return $returnArr;
    }


    /**
     * @desc 通过渠道元数据配置文件获取 渠道可编辑属性
     * @desc 主要用于在编辑渠道时，获取可编辑的字段
     * @desc 通过 config/shipping.php 中 channel_meta_data 配置文件获取
     * @desc scope 字段可以指定在哪些场景下可编辑
     * @desc 如果 scope 不匹配，则该字段不可编辑
     *
     * @param  array   $payload
     * @param  string  $scope
     *
     * @return array
     * @throws LogicException
     */
    public static function getEditPayload(array $payload, string $scope): array
    {
        // 已提交字段集合
        $submittedKeys = array_keys($payload);


        // 只有全局配置检查 common_parameters
        if ($scope === 'main') {
            // 全局属性提交这里需要注意，前端会将 common_parameters 的内容也放在，enabled_parameters 提交上来，此处需要过滤掉
            $payload['enabled_parameters'] = array_values(
                array_diff($payload['enabled_parameters'], ShippingChannel::COMMON_PARAMETERS)
            );

            // 通用参数缺失校验：要求 COMMON_PARAMETERS 中的字段必须全部提交
            $missingCommon = array_diff(ShippingChannel::COMMON_PARAMETERS, $submittedKeys);
            if (!empty($missingCommon)) {
                throw new LogicException(self::trans('shipping-channels.update.common-parameters-not-submitted', ['parameters' => implode(',', $missingCommon)]));
            }
        }

        // 已启用参数缺失校验：enabled_parameters 列表中的字段必须全部提交
        $missingEnabled = array_diff($payload['enabled_parameters'], $submittedKeys);
        if (!empty($missingEnabled)) {
            throw new LogicException(self::trans('shipping-channels.update.enabled-parameters-not-submitted', ['parameters' => implode(',', $missingEnabled)]));
        }

        $channelMetadata = config('shipping.channel_meta_data', []);
        $canEditKey = array_filter($channelMetadata, fn($field) => $field['can_edit'] && in_array($scope, $field['scope'], true));

        return array_intersect_key($payload, $canEditKey);
    }


    /**
     * 比较两个版本号
     * @param string $version1 第一个版本号
     * @param string $version2 第二个版本号
     * @return int 1: v1 > v2, -1: v1 < v2, 0: v1 = v2
     */
    public static function compareVersions(string $version1, string $version2): int
    {
        // 处理包含特殊字符的版本号（如v1.2.3）
        $v1 = preg_replace('/[^0-9.]/', '', $version1);
        $v2 = preg_replace('/[^0-9.]/', '', $version2);

        $v1Parts = explode('.', $v1);
        $v2Parts = explode('.', $v2);

        $maxLength = max(count($v1Parts), count($v2Parts));

        for ($i = 0; $i < $maxLength; $i++) {
            $v1Part = isset($v1Parts[$i]) ? (int)$v1Parts[$i] : 0;
            $v2Part = isset($v2Parts[$i]) ? (int)$v2Parts[$i] : 0;

            if ($v1Part > $v2Part) {
                return 1;
            }

            if ($v1Part < $v2Part) {
                return -1;
            }
        }

        return 0;
    }
}
