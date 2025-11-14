<?php

namespace App\Services\Internal\Label;

class LabelService
{
    /**
     * 获取label的md5后缀
     * @param array $labelInfo
     * @return string
     */
    public static function getLabelMd5Suffix(array $labelInfo, string $type, string $orderId): string
    {
        // 1. 完全扁平化数组
        $flattened = self::flattenArray($labelInfo);
        ksort($flattened);

        // 2. 过滤空值
        $filtered = array_filter($flattened, function ($value) {
            return $value !== '' && $value !== null;
        });

        // 3. 拼接key=value格式
        $keyValueArray = [];
        foreach ($filtered as $key => $value) {
            $keyValueArray[] = "$key=$value";
        }

        // 4. 拼接为字符串
        $resultString = implode('&', $keyValueArray);
        return sprintf('%s-%s-%s', $type, md5($resultString), $orderId);
    }

    /**
     * 完全扁平化数组
     * @param array $array
     * @param string $prefix
     * @return array
     */
    public static function flattenArray(array $array, string $prefix = '')
    {
        $result = [];
        foreach ($array as $key => $value) {
            $newKey = $prefix ? $prefix . '.' . $key : $key;

            if (is_array($value) && !empty($value)) {
                // 如果是数组且不为空，递归处理
                ksort($value);
                $result = array_merge($result, self::flattenArray($value, $newKey));
            } elseif (is_array($value) && empty($value)) {
                // 空数组忽略，不加入结果
                continue;
            } else {
                // 非数组值直接加入结果
                $result[$newKey] = $value;
            }
        }
        return $result;
    }
}
