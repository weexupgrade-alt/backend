@extends('layouts.home')

@section('content')
    @component('components.content-page')
        @slot('title')
            {{ __('actions.create') . '' . __('models.commodity')}}
        @endslot

        @slot('headerfooter')
        <div class="ant-tabs ant-tabs-top ant-pro-page-header-wrap-tabs ant-tabs-line">
            <div role="tablist" class="ant-tabs-bar ant-tabs-top-bar" tabindex="0">
                <div class="ant-tabs-nav-container">
                    <div class="ant-tabs-nav-wrap">
                        <div class="ant-tabs-nav-scroll">
                            <div class="ant-tabs-nav ant-tabs-nav-animated">
                                <div>
                                    <div class="ant-tabs-tab-active ant-tabs-tab" data-name="createCommodity">{{trans('commodities.create-new-product')}}</div>
                                    <div class="ant-tabs-tab" data-name="createCommodities">{{trans('commodities.product-information-upload')}}</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        @endslot

        @component('components.box')
        <div class="ant-card">
            <div class="ant-card-body">
                <div id="createCommodity">
                    <form method="POST" action="{{ route($routeNameSpace.'.store') }}" id="create-form" class="form-horizontal" enctype="multipart/form-data">
                        @include('home.commodities.form', ['commodity' => $commodity])
                    </form>
                </div>
                <div id="createCommodities" style="display:none;">
                    <batch-uploader
                            upload-url="{{ route($routeNameSpace. '.batch-store') }}"
                            template-url="/templates/{{ $routeNameSpace == 'bulk.commodities' ? '大宗产品批量导入模板.xlsx' : '产品批量导入模板.xlsx' }}"
                            success-redirect="{{ route($routeNameSpace . '.index') }}"
                            :form-trans='{!! json_encode(trans('app')) !!}'
                    ></batch-uploader>
                </div>
            </div>
        </div>
        @endcomponent
    @endcomponent
@endsection

@section('js')
    <script>
        $(function() {
            $('.submit-button').click(function () {
                $(this).attr('disabled', 'disabled');
                $('#create-form').submit();
            });
            $('.ant-tabs-tab').click(function() {
                $(this).addClass("ant-tabs-tab-active");
                $(this).siblings(".ant-tabs-tab").removeClass("ant-tabs-tab-active");
                $('#' + $(this).data("name")).show();
                $('#' + $(this).data("name")).siblings('div').hide();
            });
        })
    </script>
@endsection