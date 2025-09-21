<?php

namespace App\Http\Controllers\Api\V3\Strategy;

use Exception;

class StrategyManager
{
    protected string $namespace = '\\App\\Http\\Controllers\\Api\\V3\\Strategy\\Strategies\\'; // 策略类命名空间

    /**
     * 获取所有匹配的策略链
     *
     * @param string $userId 用户 ID
     * @param string $ip 请求来源 IP
     * @param string $regexPattern 匹配的正则
     * @param string|null $erpName ERP 名称
     * @return array 返回匹配到的策略实例数组
     * @throws Exception
     */
    public function getStrategies(string $userId, string $ip, string $regexPattern, string $erpName = null): array
    {
        $strategies = [];

        // 动态拼接策略类名
        $classNames = [
            $this->namespace . "V3ApiUser{$userId}Strategy",
            $this->namespace . "V3ApiIp{$this->sanitizeIp($ip)}Strategy",
        ];
        //"LINGXING_WMS" 也能保证是合法的类名, STCT-Erp 匹配
        $erpName = str_replace('_', '', $erpName);
        $erpName = str_replace('-', '', $erpName);
        if ($erpName) {
            $classNames[] = $this->namespace . "V3ApiERP{$erpName}Strategy";
        }

        // 根据正则模式动态添加策略类
        if (!empty($regexPattern)) {
            $regexClassName = $this->getStrategyFromRegex($regexPattern);
            if ($regexClassName) {
                $classNames = array_merge($classNames, $regexClassName);
            }
        }
        $classNames = array_unique($classNames);//移除重复
        // 检查类是否存在，存在则实例化并加入链中
        foreach ($classNames as $className) {
            if (class_exists($className)) {
                $strategies[] = app($className);
            }
        }
        // 没有匹配到策略时，返回默认策略
        if (empty($strategies)) {
            $defaultClass = $this->namespace . 'V3ApiDefaultStrategy';
            if (class_exists($defaultClass)) {
                $strategies[] = app($defaultClass);
            }
        }
        return $strategies;
    }

    /**
     * 对IP地址进行格式化
     *
     * @param string $ip
     * @return string
     */
    protected function sanitizeIp(string $ip): string
    {
        return str_replace('.', '_', $ip); // 将点替换为下划线
    }

    /**
     * 根据正则模式生成策略类名
     *
     * @param string $regexPattern
     * @return array 返回策略类名或 null
     * @throws Exception
     */
    protected function getStrategyFromRegex(string $regexPattern): array
    {
        $strategies = [];
        $filePath = base_path('app/Http/Controllers/Api/V3/Strategy/Strategies/');

        // 扫描目录获取所有文件
        $files = scandir($filePath);

        foreach ($files as $file) {
            // 跳过 . 和 ..
            if ($file === '.' || $file === '..') {
                continue;
            }
            // 使用正则匹配文件名
            if (preg_match($regexPattern, $file)) {
                // 去掉文件扩展名
                $baseName = pathinfo($file, PATHINFO_FILENAME);
                // 清理文件名，确保类名有效
                $cleanedName = preg_replace('/[^A-Za-z0-9]/', '', $baseName);
                // 拼接策略类名
                $className = $this->namespace . $cleanedName;
                if (class_exists($className)) {
                    $strategies[] = $className;
                }
            }
        }
        return $strategies;
    }
}
