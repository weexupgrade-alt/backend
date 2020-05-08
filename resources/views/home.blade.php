@extends('layouts.home')
@section('content')
    @component('components.content-page')
        @slot('title')
            {{ __('menu.homepage') }}
        @endslot

        @slot('headercontent')
            <div class="ant-pro-page-header-wrap-detail">
                <div class="ant-pro-page-header-wrap-main">
                    <div class="ant-pro-page-header-wrap-row">
                        <div class="ant-pro-page-header-wrap-content">
                            <div class="antd-pro-pages-dashboard-workplace-style-pageHeaderContent">
                                <div class="antd-pro-pages-dashboard-workplace-style-content" style="margin-left:0px;">
                                    <div class="antd-pro-pages-dashboard-workplace-style-contentTitle">{{__('dashboard.welcome')}}</div>
                                    <div>
                                        {{ __('dashboard.contact_phone') }}
                                        {{ __('dashboard.contact_other') }}
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="ant-pro-page-header-wrap-extraContent">
                            <div class="antd-pro-pages-dashboard-workplace-style-extraContent">
                                <div class="antd-pro-pages-dashboard-workplace-style-statItem">
                                    <div class="ant-statistic">
                                        <div class="ant-statistic-title">{{ __('dashboard.bills_count') }}</div>
                                        <div class="ant-statistic-content">
                                            <span class="ant-statistic-content-value">
                                                <a href="{{ route('home.user-statements.bill') }}">
                                                    <span class="ant-statistic-content-value-int">$ {{$amount}}</span>
                                                </a>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <div class="antd-pro-pages-dashboard-workplace-style-statItem">
                                    <div class="ant-statistic">
                                        <div class="ant-statistic-title">{{ __('dashboard.balance') }}</div>
                                        <div class="ant-statistic-content">
                                            <span class="ant-statistic-content-value">
                                                <span class="ant-statistic-content-value-int">$ {{Auth::user()->balance}}</span>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <div class="antd-pro-pages-dashboard-workplace-style-statItem">
                                    <div class="ant-statistic">
                                        <div class="ant-statistic-title">{{ __('dashboard.credit') }}</div>
                                        <div class="ant-statistic-content">
                                            <span class="ant-statistic-content-value">
                                                <span class="ant-statistic-content-value-int">$ {{Auth::user()->credit}}</span>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <div class="antd-pro-pages-dashboard-workplace-style-statItem">
                                    <div class="ant-statistic">
                                        <div class="ant-statistic-title">{{ __('dashboard.message_count') }}</div>
                                        <div class="ant-statistic-content">
                                            <span class="ant-statistic-content-value">
                                                <span class="ant-statistic-content-value-int">{{ $unreadMessageCount }}</span>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>


        @endslot
    @endcomponent
@endsection

@section('js')
    <style>
        .cursor {
            cursor: pointer;
        }
    </style>
<script>
    $(function() {
       $('.info-box').click(function() {
           var href = $(this).data('href');
           if (href) {
               window.location.href = href;
           }
       });
    });
</script>
@endsection