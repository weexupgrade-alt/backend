<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ __('menu.zipto') }} - 后台管理系统</title>
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <meta name="csrf-param" content="_token" />
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-COMPATIBLE" content="IE=edge,chrome=1"/>
    <link href="{{ mix('css/admin.css') }}" rel="stylesheet">
    <link href="/antd/vendors.276d895b.chunk.css" rel="stylesheet">
    <link href="/antd/umi.6ba022f6.css" rel="stylesheet">
    <link href="/antd/layouts__BasicLayout.c8b72758.chunk.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.staticfile.org/font-awesome/4.7.0/css/font-awesome.css">
    <link href="/css/daterangepicker.css" rel="stylesheet">
    <script>
        window.Laravel = {!! json_encode([
            'csrfToken' => csrf_token(),
            'admin' => true,
        ]) !!};
    </script>
    @yield('css')
</head>
<body>
    <div class="screen-xxl ant-design-pro ant-pro-basicLayout" id="app">
        <section class="ant-layout ant-layout-has-sider" style="min-height: 100%;">
            <aside class="ant-pro-sider-menu-sider ant-layout-sider ant-layout-sider-dark" style="flex: 0 0 256px; max-width: 256px; min-width: 256px; width: 256px;">
                <div class="ant-layout-sider-children">
                    <div class="ant-pro-sider-menu-logo" id="logo">
                        <a href="/">
                            <img src="/img/logo.png" alt="logo" style="height: 38px;">
                        </a>
                    </div>
                    @include('partials.sidebar', ['menus' => config('admin_menu'), 'user' => Auth::guard('admin')->user()]);
                </div>
            </aside>

            <section class="ant-layout" style="position: relative;">
                <header class="ant-layout-header" style="padding: 0px; width: 100%; z-index: 9;">
                    <div class="ant-pro-global-header">
                        <span class="ant-pro-global-header-trigger">
                            {{-- <i class="fa fa-outdent"></i> --}}
                        </span>
                        <div class="antd-pro-components-global-header-index-right">
                            <span>
                                <a href="#" @if(app('admin_permission_guard')->can("admin.warehouse-address.set-default")) data-toggle="dropdown" @endif class="gray-color">
                                    <span class="antd-pro-components-select-lang-index-dropDown antd-pro-components-global-header-index-action ant-dropdown-trigger">
                                        <i class="fa fa-home"></i>
                                        <?php
                                        $warehouse = \App\Warehouse::find(\Auth::guard('admin')->user()->default_warehouse);
                                        echo " " . strtoupper($warehouse->country) . " - " . $warehouse->code;
                                        ?>
                                    </span>
                                </a>
                                <ul class="dropdown-menu header-dropdown" style="right:140px;">
                                    @foreach(\App\Warehouse::orderBy('id', 'asc')->get() as $item)
                                        <a data-method="patch"
                                               href="{{ route('admin.warehouse-address.set-default', $item->id) }}" style="text-align: left;">
                                            <li class="ant-dropdown-menu-item">
                                                <i class="fa fa-home"></i>&nbsp;{{ strtoupper($item->country) ." - ". $item->code }}仓
                                            </li>
                                        </a>
                                    @endforeach
                                </ul>
                            </span>
                            <span>
                                <a href="#" data-toggle="dropdown" class="gray-color">
                                    <span class="antd-pro-components-select-lang-index-dropDown antd-pro-components-global-header-index-action ant-dropdown-trigger">
                                        @if(app()->getLocale() == 'en') 🇺🇸 English @else 🇨🇳 中文  @endif
                                    </span>
                                </a>
                                <ul class="dropdown-menu header-dropdown" style="right:30px;">
                                    <a href="/set-lang/zh_CN">
                                        <li class="ant-dropdown-menu-item">
                                            🇨🇳 中文
                                        </li>
                                    </a>
                                    <a href="/set-lang/en">
                                        <li class="ant-dropdown-menu-item">
                                            🇺🇸 English
                                        </li>
                                    </a>
                                </ul>
                            </span>
                            <span>
                                <a href="#" data-toggle="dropdown" class="gray-color">
                                    <span class="antd-pro-components-select-lang-index-dropDown antd-pro-components-global-header-index-action ant-dropdown-trigger">
                                        <i class="fa fa-bell-o"></i>
                                        <?php
                                        $messageCount = \Auth::guard('admin')->user()->unreadMessageCount();
                                        ?>
                                        @if($messageCount > 0)
                                            <span class="label label-danger">{{$messageCount}}</span>
                                        @endif
                                    </span>
                                </a>
                                <ul class="dropdown-menu header-dropdown" style="right:70px;overflow: hidden;width: 400px;height: 256px;">
                                    @foreach(\Auth::guard('admin')->user()->unreadMessages(5) as $message)
                                        <a href="/admin/messages" style="text-overflow:ellipsis;overflow:hidden;white-space:nowrap;display:block;">
                                            <li class="ant-dropdown-menu-item" style="padding:10px;border-bottom:1px solid #e8e8e8;">
                                                <i class="fa fa-envelope text-aqua"></i>&nbsp;&nbsp;{{ \App\Helper::showMessage($message['content'], 45) }}
                                            </li>
                                        </a>
                                    @endforeach
                                    <a href="/admin/messages">
                                        <li class="ant-dropdown-menu-item" style="padding:10px;text-align:center;">查看全部</li>
                                    </a>
                                </ul>
                            </span>
                            <span class="antd-pro-components-global-header-index-action antd-pro-components-global-header-index-account ant-dropdown-trigger">
                                <span class="antd-pro-components-global-header-index-name"><a href="/admin/logout" class="gray-color" data-method="DELETE">{{trans('app.logout')}}</a></span>
                            </span>
                        </div>
                    </div>
                </header>
                <main class="ant-pro-basicLayout-content ant-pro-basicLayout-has-header ant-layout-content" style="min-height: 1024px;">
                    @yield('content')
                </main>
            </section>
        </section>
    </div>

    <script src="/js/jquery.min.js"></script>
    <script src="{{ mix('js/admin.js') }}"></script>
    <script src="{{ mix('js/app.js') }}"></script>
    <script src="/js/rails.js"></script>
    <script src="/js/moment.min.js"></script>
    <script src="/js/daterangepicker.js"></script>
    <script>
    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        }
    });
    </script>
    @yield('js')
    <script>
        Vue.config.lang = '{{ \App::getLocale() }}';
        Object.keys(Locales).forEach(function (lang) {
            Vue.locale(lang, Locales[lang])
        });

        Vue.http.interceptors.push(function (request, next) {
            request.headers.map['X-CSRF-TOKEN'] = [Laravel.csrfToken];
            next();
        });

        var app = new Vue({
            el: '#app'
        });
    </script>
</body>
</html>
