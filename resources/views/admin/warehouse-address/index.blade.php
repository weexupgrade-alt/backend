@extends('layouts.admin')

@section('content')
    @component('components.content-page')
        @slot('title')
            {{ __('仓库管理') }}
        @endslot

        @component('components.box')

            <?php
            $columns = [
                [
                    'title' => 'ID',
                    'key' => 'id'
                ],
                [
                    'title' => __('仓库代码'),
                    'html' => true,
                    'key' => 'code'
                ],
                [
                    'title' => __('国家'),
                    'html' => true,
                    'key' => 'country'
                ],
                [
                    'title' => __('联系人'),
                    'html' => true,
                    'key' => 'contact_name'
                ],
                [
                    'title' => __('联系电话'),
                    'key' => 'phone'
                ],
                [
                    'title' => __('邮编'),
                    'key' => 'postal_code'
                ],
                [
                    'title' => '州',
                    'key' => 'state'
                ],
                [
                    'title' => '城市',
                    'key' => 'city'
                ],
                [
                    'title' => '地址1',
                    'key' => 'street1'
                ],
                [
                    'title' => '地址2',
                    'key' => 'street2'
                ],
                [
                    'title' => '状态',
                    'html' => true,
                    'render' => function($item) {
                        if(\Auth::guard('admin')->user()->default_warehouse == $item->id){
                            return '<span class="label label-primary">默认</span>';
                        }
                    }
                ],
            ];
            ?>
            @component('partials.resource-list-table', [
               'resources' => $addresses,
               'columns' => $columns
            ])
                @slot('actions')
                    @if(app('admin_permission_guard')->can('admin.warehouse-address.edit'))
                        <a class="ivu-btn ivu-btn-primary ivu-btn-small"
                           href="{{ route('admin.warehouse-address.edit', '$resourceId') }}">{{ __('actions.edit') }}</a>
                        <a class="ivu-btn ivu-btn-primary ivu-btn-small" data-method="patch"
                           href="{{ route('admin.warehouse-address.set-default', '$resourceId') }}">{{ __('设置默认') }}</a>
                    @endif
                @endslot
            @endcomponent
        @endcomponent
    @endcomponent
@endsection
