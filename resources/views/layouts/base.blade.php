<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ __('menu.zipto') }} @yield('title') </title>
    <meta name="csrf-token" content="{{ csrf_token() }}"/>
    <meta name="csrf-param" content="_token"/>
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-COMPATIBLE" content="IE=edge,chrome=1"/>
    <link href="{{ mix('css/home.css') }}" rel="stylesheet">
    <link href="/antd/vendors.276d895b.chunk.css" rel="stylesheet">
    <link href="/antd/umi.6ba022f6.css" rel="stylesheet">
    <link href="/antd/layouts__BasicLayout.c8b72758.chunk.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.staticfile.org/font-awesome/4.7.0/css/font-awesome.css">
    <link href="/css/daterangepicker.css" rel="stylesheet">
    <script>
        window.Laravel = {!! json_encode([
            'csrfToken' => csrf_token(),
        ]) !!};
    </script>
    @yield('css')
    @stack('header-js')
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
                    @include('partials.sidebar', ['menus' => $menu]);
                </div>
            </aside>

            <section class="ant-layout" style="position: relative;">
                <header class="ant-layout-header" style="padding: 0px; width: 100%; z-index: 9;">
                    <div class="ant-pro-global-header">
                        <span class="ant-pro-global-header-trigger">
                            {{-- left icon --}}
                        </span>
                        <div class="antd-pro-components-global-header-index-right">
                            <span>
                                <a href="#" data-toggle="dropdown" class="gray-color">
                                    <span class="antd-pro-components-select-lang-index-dropDown antd-pro-components-global-header-index-action ant-dropdown-trigger">
                                        <i class="fa fa-home"></i>
                                        <?php
                                        $warehouse = \App\Warehouse::find(\Auth::user()->default_warehouse);
                                        echo " " . strtoupper($warehouse->country) . " - " . $warehouse->code;
                                        ?>
                                    </span>
                                </a>
                                <ul class="dropdown-menu header-dropdown" style="right:340px;">
                                    @foreach(\App\Warehouse::get() as $item)
                                        <a data-method="patch"
                                               href="{{ route('home.warehouse-address.set-default', $item->id) }}" style="text-align: left;">
                                            <li class="ant-dropdown-menu-item">
                                                <i class="fa fa-home"></i>&nbsp;{{ strtoupper($item->country) . " - " . $item->code . __('dashboard.warehouse_suffix') }}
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
                                <ul class="dropdown-menu header-dropdown" style="right:250px;">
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
                                        $messageCount = \Auth::user()->unreadMessageCount();
                                        ?>
                                        @if($messageCount > 0)
                                            <span class="label label-danger">{{$messageCount}}</span>
                                        @endif
                                    </span>
                                </a>
                                <ul class="dropdown-menu header-dropdown" style="right:270px;overflow: hidden;width: 400px;height: 256px;">
                                    @foreach(\Auth::user()->unreadMessages(5) as $message)
                                        <a href="/home/messages" style="text-overflow:ellipsis;overflow:hidden;white-space:nowrap;display:block;">
                                            <li class="ant-dropdown-menu-item" style="padding:10px;border-bottom:1px solid #e8e8e8;">
                                                <i class="fa fa-envelope text-aqua"></i>&nbsp;&nbsp;{{ \App\Helper::showMessage($message['content'], 45) }}
                                            </li>
                                        </a>
                                    @endforeach
                                    <a href="/home/messages">
                                        <li class="ant-dropdown-menu-item" style="padding:10px;text-align:center;">查看全部</li>
                                    </a>
                                </ul>
                            </span>
                            <span>
                                <a href="#" data-toggle="dropdown" class="gray-color">
                                    <span class="antd-pro-components-select-lang-index-dropDown antd-pro-components-global-header-index-action ant-dropdown-trigger">
                                        <i class="glyphicon glyphicon-user"></i>
                                        {{__('dashboard.select_amazon_account_id')}}
                                    </span>
                                </a>
                                <ul class="dropdown-menu header-dropdown" style="right:140px;overflow: hidden;width: 400px;height: 100px;">
                                    @foreach(\App\MwsAccount::where('user_id', \Auth::user()->id)->orderBy('id')->get() as $account)
                                        <a href="javascript:void(0)" style="text-overflow:ellipsis;overflow:hidden;white-space:nowrap;display:block;">
                                            <li class="ant-dropdown-menu-item select-mws-account" data-id="{{ $account['id'] }}" style="padding:10px;border-bottom:1px solid #e8e8e8;">
                                                @if($account->status == 1)
                                                    <i class="glyphicon glyphicon-star"></i>
                                                @else
                                                    <i class="glyphicon glyphicon-star-empty"></i>
                                                @endif

                                                {{ $account['aws_access_key_id'] }}
                                            </li>
                                        </a>
                                    @endforeach
                                </ul>
                            </span>
                            <span class="antd-pro-components-global-header-index-action antd-pro-components-global-header-index-account ant-dropdown-trigger">
                                <span class="antd-pro-components-global-header-index-name">{{ \Auth::user()->id }}</span>
                            </span>
                            <span class="antd-pro-components-global-header-index-action antd-pro-components-global-header-index-account ant-dropdown-trigger">
                                <span class="antd-pro-components-global-header-index-name"><a href="/home/logout" class="gray-color" data-method="DELETE">{{trans('app.logout')}}</a></span>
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
    <script src="{{ mix('js/home.js') }}"></script>
    <script src="{{ mix('js/app.js') }}"></script>
    <script src="/js/rails.js"></script>
    <script src="/js/moment.min.js"></script>
    <script src="/js/daterangepicker.js"></script>
    @yield('js')
    <script>
        Vue.config.lang = '{{ \App::getLocale() }}';
        Object.keys(window.Locales).forEach(function (lang) {
            Vue.locale(lang, Locales[lang])
        });

        Vue.http.interceptors.push(function (request, next) {
            request.headers.map['X-CSRF-TOKEN'] = [Laravel.csrfToken];
            next();
        });

        var app = new Vue().$mount('#app');

        $(function () {
            $('.dropdown-toggle').click(function () {
                $(this).parent().addClass('open');
            });

            $(".select-mws-account").click(function () {
                $.post('/home/mws-accounts/select-account',{id:$(this).data('id')},function(data){
                    alert(data.message);
                    window.location.reload();
                })
            })
        });

        @if (app('message_server')->getUnreadMessageCount(\Auth::user()->id)['data'] > 0)
        var timer = "";
        var originTitle = document.title;
        var penddingText = "*您有{{ app('message_server')->getUnreadMessageCount(\Auth::user()->id)['data'] }}条未读消息" + "-" + originTitle;

        timer = window.setInterval(function () {
            document.title = document.title == originTitle ? penddingText : originTitle;
        }, 500);
        @endif
    </script>
</body>
</html>
