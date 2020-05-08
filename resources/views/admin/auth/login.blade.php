<!DOCTYPE html>
<html lang="{{ config('app.locale') }}">
    <head>
        <meta charset="utf-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <!-- CSRF Token -->
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name') }}管理登录</title>

        <!-- Styles -->
        <link href="/antd/vendors.276d895b.chunk.css" rel="stylesheet">
        <link href="/antd/umi.6ba022f6.css" rel="stylesheet">
        <link href="/antd/layouts__UserLayout.6ee7625f.chunk.css" rel="stylesheet">
        <link href="/antd/p__user__login.5766d1ee.chunk.css" rel="stylesheet">
        <link href="{{ mix('css/admin.css') }}" rel="stylesheet">

        <script>
            window.Laravel = {!! json_encode([
                'csrfToken' => csrf_token(),
            ]) !!};
        </script>
    </head>
    <body>
        <div class="antd-pro-layouts-user-layout-container">
            <div class="antd-pro-layouts-user-layout-content" style="margin-top:200px;">
                <div class="antd-pro-layouts-user-layout-top">
                    <div class="antd-pro-layouts-user-layout-header">
                        <span class="antd-pro-layouts-user-layout-title">至美通后台</span>
                    </div>
                    <div class="antd-pro-layouts-user-layout-desc">欢迎使用至美通，请输入账号密码进行登录</div>
                </div>
                <div class="antd-pro-pages-user-login-style-main">
                    <div class="antd-pro-pages-user-login-components-login-index-login">
                        <form method="POST" action="{{ route('admin.login') }}" class="ant-form ant-form-horizontal">
                            @csrf
                            <div class="ant-tabs ant-tabs-top ant-tabs-line ant-tabs-no-animation">
                                <div class="ant-tabs-content ant-tabs-content-no-animated ant-tabs-top-content">
                                    <div role="tabpanel" aria-hidden="false" class="ant-tabs-tabpane ant-tabs-tabpane-active">
                                        <div tabindex="0" role="presentation" style="width: 0px; height: 0px; overflow: hidden; position: absolute;"></div>
                                        <div class="ant-row ant-form-item">
                                            <div class="ant-col ant-form-item-control-wrapper">
                                                <div class="ant-form-item-control">
                                                    <span class="ant-form-item-children">
                                                        <span class="ant-input-affix-wrapper ant-input-affix-wrapper-lg">
                                                            <span class="ant-input-prefix">
                                                                {{-- icon --}}
                                                            </span>
                                                            <input id="username" name="username" placeholder="用户名" type="text" class="ant-input ant-input-lg" value="{{ old('username') }}">
                                                        </span>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="ant-row ant-form-item">
                                            <div class="ant-col ant-form-item-control-wrapper">
                                                <div class="ant-form-item-control">
                                                    <span class="ant-form-item-children">
                                                        <span class="ant-input-affix-wrapper ant-input-affix-wrapper-lg">
                                                            <span class="ant-input-prefix">
                                                                {{-- icon --}}
                                                            </span>
                                                            <input type="password" name="password" id="password" placeholder="密码" class="ant-input ant-input-lg" value="">
                                                        </span>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div>
                                <label class="ant-checkbox-wrapper ant-checkbox-wrapper-checked">
                                    <span>
                                        <input type="checkbox" id="remember" {{ old('remember') ? 'checked' : '' }} name="remember">
                                        <span>自动登录</span>
                                    </span>
                                </label>
                            </div>
                            <div class="ant-row ant-form-item">
                                <div class="ant-col ant-form-item-control-wrapper">
                                    <div class="ant-form-item-control">
                                        <span class="ant-form-item-children">
                                            <button type="submit" class="ant-btn antd-pro-pages-user-login-components-login-index-submit ant-btn-primary ant-btn-lg ant-btn-two-chinese-chars">
                                                <span>登录</span>
                                            </button>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        <!-- Scripts -->
        <script src="{{ mix('js/admin.js') }}"></script>
    </body>
</html>
