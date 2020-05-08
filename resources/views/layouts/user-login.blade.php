<!DOCTYPE html>
<html lang="{{ config('app.locale') }}">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- CSRF Token -->
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ __('menu.zipto') }}</title>

    <!-- Styles -->
    <link href="{{ mix('css/app.css') }}" rel="stylesheet">
    <link href="/antd/vendors.276d895b.chunk.css" rel="stylesheet">
    <link href="/antd/umi.6ba022f6.css" rel="stylesheet">
    <link href="/antd/layouts__BasicLayout.c8b72758.chunk.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.staticfile.org/font-awesome/4.7.0/css/font-awesome.css">

    <!-- Scripts -->
    <script>
        window.Laravel = {!! json_encode([
            'csrfToken' => csrf_token(),
        ]) !!};
    </script>
</head>
<body>
    <div id="app">
        <div class="ant-design-pro ant-pro-basicLayout screen-xxl ant-pro-basicLayout-topmenu">
            <section class="ant-layout ant-layout-has-sider" style="min-height: 100%;">
                <section class="ant-layout" style="position: relative;">
                    <header class="ant-pro-top-menu ant-layout-header" style="padding: 0px; width: 100%; z-index: 9;">
                        <div class="ant-pro-top-nav-header">
                            <div class="ant-pro-top-nav-header-main wide">
                                <div class="ant-pro-top-nav-header-left">
                                    <div class="ant-pro-top-nav-header-logo">
                                        <a href="http://www.zipto.cn" target="_blank">
                                            <img src="/img/logo.png" style="height: 38px;"/>
                                        </a>
                                    </div>
                                </div>
                                <div class="ant-pro-top-nav-header-menu">
                                    <ul class="ant-menu top-nav-menu ant-menu-dark ant-menu-root ant-menu-horizontal">
                                        {{-- nav list --}}
                                    </ul>
                                </div>
                                <div style="flex:auto;">
                                    <div class="antd-pro-components-global-header-index-right  antd-pro-components-global-header-index-dark">
                                        @if (Auth::guest())
                                        <span>
                                            @if(app()->getLocale() == 'en')
                                            <a class="white-color" href="/set-lang/zh_CN">
                                                <span class="antd-pro-components-select-lang-index-dropDown antd-pro-components-global-header-index-action ant-dropdown-trigger">
                                                    中文
                                                </span>
                                            </a>
                                            @else
                                            <a class="white-color" href="/set-lang/en">
                                                <span class="antd-pro-components-select-lang-index-dropDown antd-pro-components-global-header-index-action ant-dropdown-trigger">
                                                    English
                                                </span>
                                            </a>
                                            @endif
                                        </span>
                                        <span>
                                            <a class="white-color" href="{{ route('login') }}">
                                                <span class="antd-pro-components-select-lang-index-dropDown antd-pro-components-global-header-index-action ant-dropdown-trigger">
                                                    {{ __('登录') }}
                                                </span>
                                            </a>
                                        </span>
                                        <span>
                                            <a class="white-color" href="{{ route('register') }}">
                                                <span class="antd-pro-components-select-lang-index-dropDown antd-pro-components-global-header-index-action ant-dropdown-trigger">
                                                    {{ __('注册') }}
                                                </span>
                                            </a>
                                        </span>
                                        <span class="antd-pro-components-select-lang-index-dropDown antd-pro-components-global-header-index-action ant-dropdown-trigger">
                                            <img  style="CURSOR: pointer;"
                                                onclick="javascript:window.open('http://b.qq.com/webc.htm?new=0&sid=3114628396&o=portal.zipto.cn&q=7', '_blank', 'height=502, width=644,toolbar=no,scrollbars=no,menubar=no,status=no');"
                                                border="0"
                                                SRC=http://wpa.qq.com/pa?p=1:3114628396:1
                                                alt="点击这里给我发消息" />
                                        </span>
                                            @else
                                                <li class="dropdown">
                                                    <a href="#" class="dropdown-toggle" data-toggle="dropdown" role="button" aria-expanded="false">
                                                        {{ Auth::user()->name }} <span class="caret"></span>
                                                    </a>

                                                    <ul class="dropdown-menu" role="menu">
                                                        <li>
                                                            <a href="{{ route('logout') }}"
                                                                onclick="event.preventDefault();
                                                                        document.getElementById('logout-form').submit();">
                                                                Logout
                                                            </a>

                                                            <form id="logout-form" action="{{ route('logout') }}" method="POST" style="display: none;">
                                                                {{ csrf_field() }}
                                                            </form>
                                                        </li>
                                                    </ul>
                                                </li>
                                            @endif
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </header>
                    <main class="ant-pro-basicLayout-content ant-pro-basicLayout-has-header ant-layout-content">
                        @yield('content')
                    </main>
                </section>
            </section>
        </div>
    </div>

    <!-- Scripts -->
    <script src="{{ mix('js/app.js') }}"></script>
</body>
</html>
