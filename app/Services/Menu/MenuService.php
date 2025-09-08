<?php

namespace App\Services\Menu;

class MenuService
{
    /**
     * 通过key列表筛选菜单（保留树形结构）
     * @param array $menues 配置中的菜单数据
     * @param array $allowedGroups 允许访问的菜单组列表
     * @return array
     */
    public function filterMenusByKeys(array $menues, array $allowedGroups): array
    {
        // 过滤没有子菜单的菜单组
        $allowedGroups = array_filter($allowedGroups, function ($value) {
            return !empty($value);
        });

        $filteredMenus = [];

        foreach ($menues as $menu) {
            $menuKey = $menu['key'] ?? null;
            if (!$menuKey || !isset($allowedGroups[$menuKey])) {
                continue; // 跳过未授权的菜单组
            }

            // 获取该菜单组的授权子菜单列表
            $allowedSubKeys = $allowedGroups[$menuKey];
            $menuItem = $menu;

            // 过滤一级子菜单（仅保留授权项）
            if (!empty($menu['children'])) {
                $menuItem['children'] = array_filter(
                    $menu['children'],
                    function ($child) use ($allowedSubKeys) {
                        return in_array($child['key'] ?? null, $allowedSubKeys);
                    }
                );
                // 重置数组索引
                $menuItem['children'] = array_values($menuItem['children']);
            }

            // 仅保留有子菜单或本身有权限的菜单组
            if (!empty($menuItem['children']) || in_array($menuKey, $allowedSubKeys)) {
                $filteredMenus[] = $menuItem;
            }
        }

        return $filteredMenus;
    }
}
