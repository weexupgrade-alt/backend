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

    <!-- Scripts -->
    <script>
        window.Laravel = {!! json_encode([
            'csrfToken' => csrf_token(),
        ]) !!};
    </script>
</head>
<body>
<div id="app">
    <nav class="navbar navbar-default">
        <div class="container-fluid">
            <!-- Brand and toggle get grouped for better mobile display -->
            <div class="navbar-header">
                @if(Route::currentRouteName() != 'weixin.search.index')
                <button type="button" class="navbar-toggle collapsed" data-toggle="collapse" data-target="#bs-example-navbar-collapse-1" aria-expanded="false">
                    <span class="sr-only">Toggle navigation</span>
                    <span class="icon-bar"></span>
                    <span class="icon-bar"></span>
                    <span class="icon-bar"></span>
                </button>
                @endif
                <a class="navbar-brand" href="#">导航-{{$title}}</a>
            </div>

            <!-- Collect the nav links, forms, and other content for toggling -->
            <div class="collapse navbar-collapse" id="bs-example-navbar-collapse-1">
                <ul class="nav navbar-nav">
                    <li><a href="{{ route('weixin.warehouse.commodities') }}">小包库存</a></li>
                    <li><a href="{{ route('weixin.bulk.commodities') }}">大宗库存</a></li>
                    <li><a href="{{ route('weixin.warehouse-entries') }}">头程入库订单</a></li>
                    <li><a href="{{ route('weixin.outbound-orders') }}">头程出库订单</a></li>
                    <li><a href="{{ route('weixin.bulk-warehouse-entries') }}">大宗入库订单</a></li>
                    <li><a href="{{ route('weixin.bulk-outbound-orders') }}">大宗出库订单</a></li>
                    <li><a href="{{ route('weixin.return-plan') }}">退仓订单</a></li>
                </ul>
            </div><!-- /.navbar-collapse -->
        </div><!-- /.container-fluid -->
    </nav>
    <div class="content-wrapper">
        <section class="content-header">
            @yield('content')
        </section>
    </div>
</div>

<!-- Scripts -->
<script src="{{ mix('js/app.js') }}"></script>
</body>
</html>
