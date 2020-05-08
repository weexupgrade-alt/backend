@extends('layouts.home')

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
    @component('components.content-page')
        @slot('title')
            {{trans('return-orders.return-order-list')}}
        @endslot

        @slot('headerfooter')
        <div class="ant-tabs ant-tabs-top ant-pro-page-header-wrap-tabs ant-tabs-line">
            <div role="tablist" class="ant-tabs-bar ant-tabs-top-bar">
                <div class="ant-tabs-nav-container">
                    <div class="ant-tabs-nav-wrap">
                        <div class="ant-tabs-nav-scroll">
                            <div class="ant-tabs-nav ant-tabs-nav-animated">
                                <div>
                                    <div class="ant-tabs-tab @if($currentState == App\ReturnOrder::STATE_DRAFT) ant-tabs-tab-active @endif">
                                        <a href="{{ route($routeNameSpace . '.index', ['currentState' => App\ReturnOrder::STATE_DRAFT]) }}">
                                            {{ trans('return-orders.draft') }} ({{ $draftCount }})
                                        </a>
                                    </div>
                                    <div class="ant-tabs-tab @if($currentState == 'confirmed') ant-tabs-tab-active @endif">
                                        <a href="{{ route($routeNameSpace . '.index', ['currentState' => 'confirmed']) }}">
                                            {{ trans('return-orders.confirmed') }} ({{ $confirmCount }})
                                        </a>
                                    </div>
                                    <div class="ant-tabs-tab @if($currentState == App\ReturnOrder::STATE_FINISHED) ant-tabs-tab-active @endif">
                                        <a href="{{ route($routeNameSpace . '.index', ['currentState' => App\ReturnOrder::STATE_FINISHED]) }}">
                                            {{ trans('return-orders.completed') }} ({{ $finishedCount }})
                                        </a>
                                    </div>
                                    <div class="ant-tabs-tab @if($currentState == 'deleted') ant-tabs-tab-active @endif">
                                        <a href="{{ route($routeNameSpace . '.index', ['currentState' => 'deleted']) }}">
                                            {{ trans('return-orders.deleted') }} ({{ $deletedCount }})
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        @endslot

        @component('components.box')
            @include('components.search-form', [
                'fields' => [
                    [
                        'name' => trans('return-orders.order-id'),
                        'key' => 'queryOrderId',
                        'value' => $queryOrderId
                    ],
                    [
                        'type' => 'hidden',
                        'key' => 'currentState',
                        'value' => $currentState,
                    ]
                ]
            ])
            @component('partials.resource-list-table', [
                'resources' => $orders,
                'columns' => [
                    [
                        'title' => trans('return-orders.order-id'),
                        'key' => 'orderId'
                    ],
                    [
                        'title' => trans('return-orders.reference-number'),
                        'key' => 'ref_no'
                    ],
                    [
                        'title' => trans('return-orders.shipping-method'),
                        'key' => 'shipping_channel_key'
                    ],
                    [
                        'title' => trans('return-orders.operation'),
                        'html' => true,
                        'render' => function($item) use ($currentState){
                            $editUrl = route('home.return-orders.edit', $item);
                            $deleteUrl = route('home.return-orders.destroy', $item);
                            $confirmUrl = route('home.return-orders.confirm', $item);
                            $viewUrl = route('home.return-orders.show', $item);
                            $editTrackingUrl = route('home.shipping-orders.edit-order-manually', ['id' => $item->id, 'orderType' => 'return-order']);

                            if (app('permission_guard')->can(\App\ReturnOrder::permissionNameOfAction('edit'))) {
                                $editButton = "<a href='{$editUrl}' class='ivu-btn ivu-btn-primary ivu-btn-small'>".trans('app.edit')."</a> ";
                                $confirmButton = "<a href='{$confirmUrl}' class='ivu-btn ivu-btn-success ivu-btn-small' data-confirm='".trans('app.confirm-confirm-order')."？' data-disable-with='".trans('app.confirming-order')."...' data-method='patch'>".trans('app.confirm-order')."</a> ";
                                $editTrackingButton = " <button data-edit-url='{$editTrackingUrl}' class='ivu-btn ivu-btn-primary ivu-btn-small edit-tracking-button'>".trans('app.add-shipping-info')."</button> ";
                            } else {
                                $editButton = '';
                                $confirmButton = '';
                                $editTrackingButton = '';
                            }

                            if (app('permission_guard')->can(\App\ReturnOrder::permissionNameOfAction('destroy'))) {
                                $deleteButton = "<a href='{$deleteUrl}' class='ivu-btn ivu-btn-error ivu-btn-small' data-confirm='".trans('app.confirm-delete')."？' data-method='delete'>".trans('app.delete')."</a>";
                            } else {
                                $deleteButton = '';
                            }

                            if (app('permission_guard')->can(\App\ReturnOrder::permissionNameOfAction('show'))) {
                                $viewButton = "<button data-order-url='{$viewUrl}' class='ivu-btn ivu-btn-primary ivu-btn-small view-button'>".trans('app.view')."</button>";
                            } else {
                                $viewButton = '';
                            }

                            $res = null;

                            if ($item->deleted_at) {
                                return $viewButton;
                            }

                            if ($currentState ==  App\ReturnOrder::STATE_DRAFT) {
                                $res = $editButton . $confirmButton . $deleteButton;
                            } else if ($currentState == 'confirmed') {
                                if ($item->isUserDefinedChannelOrder()) {
                                    $downloadButton = '';
                                } else {
                                    $labelUrl = $item->label_image_url;
                                    $downloadButton = " <a href='{$labelUrl}' target='_blank' class='ivu-btn ivu-btn-primary ivu-btn-small'>下载label</a>";
                                }

                                $res = $viewButton . $downloadButton;
                            } else if ($currentState == App\ReturnOrder::STATE_FINISHED) {
                                return $viewButton;
                            }

                            if ($item->isUserDefinedChannelOrder()) {
                                $res .= $editTrackingButton;
                            }

                            return $res;
                        }
                    ]
                ]
            ])
            @endcomponent
            @include('components.paginate', ['resource' => $orders])
        @endcomponent
    @endcomponent
@endsection

@section('js')
    <script>
        $(function() {
            $(".view-button").click(function() {
                $.get($(this).data('order-url'), function(res) {
                    bootbox.alert({
                        size: 'large',
                        title: '订单详情',
                        message: res
                    })
                });
            });

            $(".edit-tracking-button").click(function() {
                $.get($(this).data('edit-url'), function(res) {
                    bootbox.alert({
                        size: 'large',
                        title: '补充物流信息',
                        message: res
                    })
                });
            });
        });
    </script>
@endsection
