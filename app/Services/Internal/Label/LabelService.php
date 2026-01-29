<?php

namespace App\Services\Internal\Label;

use App\Helper;
use App\Services\Internal\Notify\Feishu;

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

    /**
     * 校验label的md5后缀是否一致
     * @param string $labelImageUrl
     * @param array $waitCheckStrings
     * @param string $orderId
     * @param string $type
     * @return void
     */
    public static function validateLabelConsistency(string $labelImageUrl, array $waitCheckStrings, string $orderId, string $type)
    {
        $validateInfo = [
            'type' => $type,
            'orderId' => $orderId,
            'labelImageUrl' => $labelImageUrl,
            'labelMd5SuffixFromUrl' => $waitCheckStrings['labelMd5SuffixFromUrl'],
            'labelMd5SuffixFromDb' => $waitCheckStrings['labelMd5SuffixFromDb'],
            'labelMd5SuffixFromLastLog' => $waitCheckStrings['labelMd5SuffixFromLastLog'],
        ];

        if (isset($waitCheckStrings['labelMd5SuffixFromNow'])) {
            $validateInfo['labelMd5SuffixFromNow'] = $waitCheckStrings['labelMd5SuffixFromNow'];
        }

        $stringsForCheck = array_values($waitCheckStrings);
        $labelInfo = "```json" . PHP_EOL;
        $labelInfo .= json_encode($validateInfo, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $labelInfo .= PHP_EOL . "```" . PHP_EOL;
        if (count(array_unique($stringsForCheck)) !== 1) {
            // 发布第一阶段，允许更新，只进行飞书通知
            $msg = "订单:{$orderId} 更新 label_image_url 异常，label_md5 信息不匹配" . PHP_EOL;
            $msg .= $labelInfo;
            Helper::WriteLog('validate-outbound-orders-label-consistency', $msg);
            Feishu::sendNotifyText($msg, Feishu::LEVEL_ERROR);

            // 发布第二阶段，阻断业务不允许更新
            // TODO
        } else {
            $msg = "订单:{$orderId} 更新 label_image_url 成功，label_md5 信息匹配" . PHP_EOL;
            $msg .= $labelInfo;
            Helper::WriteLog('validate-outbound-orders-label-consistency', $msg);
        }
    }
}
