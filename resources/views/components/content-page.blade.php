<div class="ant-pro-basicLayout-children-content-wrap">
    <div class="ant-pro-page-header-wrap">
        <div class="ant-pro-page-header-wrap-page-header-warp">
            <div class="ant-pro-grid-content">
                <div class="ant-page-header has-breadcrumb ant-page-header-ghost @if(isset($headerfooter)) has-footer @endif">
                    <div class="ant-breadcrumb">
                        <span>
                            <span class="ant-breadcrumb-link">
                                @if(starts_with(\Route::currentRouteName(), 'admin'))
                                <a href="/admin">首页</a>
                                @else
                                <a href="/">首页</a>
                                @endif
                            </span>
                            <span class="ant-breadcrumb-separator">/</span>
                        </span>
                        <span>
                            <span class="ant-breadcrumb-link">
                                <span>{{ $title }}</span>
                            </span>
                            <span class="ant-breadcrumb-separator">/</span>
                        </span>
                    </div>
                    <div class="ant-page-header-heading">
                        <span class="ant-page-header-heading-title">{{ $title }}</span>
                        @if(isset($totalcount))
                            <span style="font-size:16px;line-height:32px;">({{$totalcount}})</span>
                        @endif
                    </div>
                    @if(isset($headercontent))
                    <div class="ant-page-header-content">
                        {{ $headercontent }}
                    </div>
                    @endif
                    @if(isset($headerfooter))
                    <div class="ant-page-header-footer">
                        {{ $headerfooter }}
                    </div>
                    @endif
                </div>
            </div>
        </div>
        @include('partials.flash-message')
        {{ $slot }}
    </div>
</div>