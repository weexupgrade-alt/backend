@extends('layouts.admin')

@section('css')
<style>
.ant-tabs-tab a {
    color:rgba(0, 0, 0, 0.65);
}
.ant-tabs-tab-active a {
    color: #1890ff;
}
</style>
@endsection

@section('content')
    @component('components.content-page', ['title' => __('menu.sort')])
        @slot('headerfooter')
        <div class="ant-tabs ant-tabs-top ant-pro-page-header-wrap-tabs ant-tabs-line">
            <div role="tablist" class="ant-tabs-bar ant-tabs-top-bar">
                <div class="ant-tabs-nav-container">
                    <div class="ant-tabs-nav-wrap">
                        <div class="ant-tabs-nav-scroll">
                            <div class="ant-tabs-nav ant-tabs-nav-animated">
                                <div>
                                    <div class="ant-tabs-tab @if($type == 'create') ant-tabs-tab-active @endif">
                                        <a href="{{ route('admin.batch-outbound-orders.create') }}">{{ __('states.waiting_group') }}</a>
                                    </div>
                                    <div class="ant-tabs-tab @if($type == 'index' && isset($queryState) && $queryState == 'sorting') ant-tabs-tab-active @endif">
                                        <a href="{{ route('admin.batch-outbound-orders.index') }}">{{ __('states.sorting') }}</a>
                                    </div>
                                    <div class="ant-tabs-tab @if($type == 'index' && isset($queryState) && $queryState == 'sorted') ant-tabs-tab-active @endif">
                                        <a href="{{ route('admin.batch-outbound-orders.index', ['queryState' => 'sorted']) }}">{{ __('states.sorted') }}</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        @endslot

        {{ $content }}
    @endcomponent
@endsection

@section('js')
  @if(isset($js))
    {{ $js }}
  @endisset
@endsection
