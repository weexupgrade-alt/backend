<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools;

use App\Exceptions\LogicException;
use SimpleXMLElement;

class SfTools
{
    public static function makeSign(): string
    {
        $str = '<order></order>123456';
        return urlencode(base64_encode(md5($str, true)));
    }

    /**
     * 将 XML 字符串或 SimpleXMLElement 转为 PHP 数组。
     *
     * 特性：
     * - 保留属性（默认使用 _attr 作为键），包括命名空间属性（键名形如 prefix:name）
     * - 节点文本内容使用 _text 作为键（当存在属性或子节点时）
     * - 支持重复节点自动组成索引数组
     * - 自闭合/空节点会返回空字符串或空数组，具体由 has children/attributes 决定
     * - 安全：禁用外部实体加载
     * - 兼容命名空间：会收集默认命名空间及带前缀命名空间下的子节点与属性。
     *
     * @param  SimpleXMLElement|string  $xml      XML 字符串或 SimpleXMLElement
     * @param  array                    $options  可选项：
     *                                            - 'attr_key' => '_attr'  属性键名
     *                                            - 'text_key' => '_text'  文本键名
     *                                            - 'always_array' => []   这些标签名始终以数组形式呈现
     *
     * @return array
     * @throws LogicException
     *
     * 使用示例（包含命名空间属性/子节点）：
     * <Body xsi:type="canghaiSkuSendRequestBodyDTO" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
     *   <DownloadOmsItemRequest>...</DownloadOmsItemRequest>
     * </Body>
     * 转换后：
     * [
     *   'Body' => [
     *     '_attr' => ['xsi:type' => 'canghaiSkuSendRequestBodyDTO'],
     *     'DownloadOmsItemRequest' => [...]
     *   ]
     * ]
     */
    public static function xmlToArray(SimpleXMLElement|string $xml, array $options = []): array
    {
        $attrKey = $options['attr_key'] ?? '_attr';
        $textKey = $options['text_key'] ?? '_text';
        $alwaysArray = array_flip($options['always_array'] ?? []);

        if ($xml instanceof SimpleXMLElement) {
            $root = $xml;
        } else {
            $useInternalErrors = libxml_use_internal_errors(true);
            try {
                $root = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
            } finally {
                libxml_use_internal_errors($useInternalErrors);
            }
            if ($root === false) {
                throw new LogicException('提供的字符串不是有效的 XML 格式');
            }
        }

        $convert = function (SimpleXMLElement $element) use (&$convert, $attrKey, $textKey, $alwaysArray) {
            $result = [];

            // 处理属性（包含命名空间属性，键名为 prefix:name）
            $attributes = [];
            // 无命名空间的属性
            foreach ($element->attributes() as $name => $value) {
                $attributes[$name] = (string)$value;
            }
            // 命名空间属性，使用前缀标注
            $nsList = $element->getNamespaces(true) ?: [];
            foreach ($nsList as $prefix => $nsUri) {
                foreach ($element->attributes($nsUri) as $name => $value) {
                    $key = ($prefix ? $prefix . ':' : '') . $name;
                    $attributes[$key] = (string)$value;
                }
            }
            if (!empty($attributes)) {
                $result[$attrKey] = $attributes;
            }

            // 统计子节点（包含默认命名空间与带前缀命名空间的子节点）
            $children = [];
            // 无命名空间的子节点
            foreach ($element->children() as $child) {
                $children[] = $child;
            }
            // 命名空间的子节点
            $nsList = $element->getNamespaces(true) ?: [];
            foreach ($nsList as $prefix => $nsUri) {
                foreach ($element->children($nsUri) as $child) {
                    $children[] = $child;
                }
            }

            if (!empty($children)) {
                // 有子节点：按标签分组
                $grouped = [];
                foreach ($children as $child) {
                    $name = $child->getName();
                    $grouped[$name][] = $convert($child);
                }
                foreach ($grouped as $name => $items) {
                    // 如果标签在 always_array 中，或数量>1，则保持为数组
                    if (isset($alwaysArray[$name]) || count($items) > 1) {
                        $result[$name] = $items;
                    } else {
                        $result[$name] = $items[0];
                    }
                }
            }

            // 处理文本内容
            $text = trim((string)$element);
            $hasText = $text !== '';
            $hasMeta = !empty($attributes) || !empty($children);

            if ($hasText && $hasMeta) {
                // 同时存在属性/子节点与文本内容
                $result[$textKey] = $text;
            }

            if ($hasText && !$hasMeta) {
                // 只有纯文本
                return $text;
            }

            if (!$hasText && !$hasMeta) {
                // 空节点（无属性、无子节点、无文本）
                return '';
            }

            return $result;
        };

        // 最外层返回包含根标签名的数组结构
        return [
            $root->getName() => $convert($root)
        ];
    }
}
