<ul class="ant-menu ant-pro-sider-menu ant-menu-dark ant-menu-root ant-menu-inline sidebar" style="padding: 16px 0px; width: 100%;">
    @foreach($menus as $topMenu)
        <?php
        if (isset($topMenu['children'])) {
            foreach ($topMenu['children'] as $index => $subMenu) {
                if (isset($subMenu['actives'])) {
                    $subMenuActives = explode('|', $subMenu['actives']);
                    if (in_array(Route::currentRouteName(), $subMenuActives)) {
                        $topMenu['children'][$index]['active'] = true;
                        $topMenu['active'] = true;
                    }
                } else {
                    $active = false;
                    if (strpos($subMenu['route'], '?') !== false) {
                        //路由参数
                        $parameters = explode('?', $subMenu['route'])[1];
                        $currentRouteParameters = http_build_query(Route::current()->parameters);

                        $active = $parameters == $currentRouteParameters;
                    } else {
                        $active = $subMenu['route'] == Route::currentRouteName();
                    }

                    if ($active) {
                        $topMenu['children'][$index]['active'] = true;
                        $topMenu['active'] = true;
                    }
                }
            }
        }else{
            if($topMenu['route'] == Route::currentRouteName()){
                $topMenu['active'] = true;
            }
        }
        ?>

        {{-- 检查是否显示 --}}
        @if(isset($user) && isset($topMenu['show']))
            @if(!call_user_func($topMenu['show'], $user))
                <?php continue; ?>
            @endif
        @endif
        {{-- 检查是否有显示的子菜单 如果没有就不显示 --}}
        <?php
            if (isset($topMenu['children'])) {
                $count = 0;

                foreach ($topMenu['children'] as $subMenu) {
                    if (!isset($subMenu['show']) || call_user_func($subMenu['show'])) {
                        // 显示
                        $count +=1;
                    }
                }

                if ($count == 0) {
                    continue;
                }

            } else {
                continue;
            }
        ?>
        <li class="ant-menu-submenu ant-menu-submenu-inline @if(isset($topMenu['children'])) treeview @endif @if(isset($topMenu['active'])) active ant-menu-sub menu-open @endif">
            <div class="ant-menu-submenu-title" style="padding-left: 36px;" href="@if(isset($topMenu['route'])){{ route($topMenu['route']) }}@else#@endif">
                @if(isset($topMenu['icon']))
                    <span class="anticon anticon-form">
                        <i class="{{ $topMenu['icon'] }}"></i>
                    </span>
                @endif
                <span>
                    @if (strpos($topMenu['title'], '.') !== false)
                        {{ __($topMenu['title']) }}
                    @else
                        {{ $topMenu['title'] }}
                    @endif
                </span>
                <i class="ant-menu-submenu-arrow"></i>
            </div>
            @if(isset($topMenu['children']))
                <ul class="ant-menu ant-menu-sub ant-menu-inline treeview-menu @if(!isset($topMenu['active'])) ant-menu-hidden @else menu-open @endif">
                    @foreach($topMenu['children'] as $subMenu)
                        @if (!isset($subMenu['show']) || call_user_func($subMenu['show']))
                            <li class="ant-menu-item @if(isset($subMenu['active'])) ant-menu-item-selected @endif" style="padding-left: 64px;">
                                <?php
                                $parameters = explode('?', $subMenu['route']);
                                $params = null;
                                $route = $subMenu['route'];

                                if (isset($parameters[1])) {
                                    list($key, $value) = explode('=', $parameters[1]);
                                    $params = [
                                        $key => $value
                                    ];
                                    $route = $parameters[0];
                                }
                                ?>

                                <a href="{{ route($route, $params) }}">

                                    @if (strpos($subMenu['title'], '.') !== false)
                                        {{ __($subMenu['title']) }}
                                    @else
                                        {{ $subMenu['title'] }}
                                    @endif
                                </a>
                            </li>
                        @endif
                    @endforeach
                </ul>
            @endif
        </li>
    @endforeach
</ul>
