@extends('layouts.home')

@section('content')
    @component('components.content-page')
        @slot('title')
            {{ __('menu.warehouse_city_management') }}
        @endslot

        @component('components.box')

            <?php
            $columns = [
                [
                    'title' => 'ID',
                    'key' => 'id'
                ],
                [
                    'title' => __('app.warehous-code'),
                    'key' => 'code'
                ],
                [
                    'title' => __('app.country'),
                    'key' => 'country'
                ],
                [
                    'title' => __('app.contact'),
                    'key' => 'contact_name'
                ],
                [
                    'title' => __('app.phone'),
                    'key' => 'phone'
                ],
                [
                    'title' => __('app.postal_code'),
                    'key' => 'postal_code'
                ],
                [
                    'title' => __('app.state'),
                    'key' => 'state'
                ],
                [
                    'title' => __('app.city'),
                    'key' => 'city'
                ],
                [
                    'title' => __('app.address').'1',
                    'key' => 'street1'
                ],
                [
                    'title' => __('app.address').'2',
                    'key' => 'street2'
                ],
                [
                    'title' => __('app.state'),
                    'html' => true,
                    'render' => function ($item) {
                        if (\Auth::user()->default_warehouse == $item->id) {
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
                    @if(app('admin_permission_guard')->can('commodity.edit-commodities'))
                        <a class="ivu-btn ivu-btn-primary ivu-btn-small" data-method="patch"
                           href="{{ route('home.warehouse-address.set-default', '$resourceId') }}">{{ __('设置默认') }}</a>
                    @endif
                @endslot
            @endcomponent
        @endcomponent
    @endcomponent
@endsection
