@extends('layouts.admin')

@section('content')
    @component('components.content-page')
        @slot('title')
            {{ __('menu.custom_index') }}
        @endslot

        @component('components.box')
            @include('components.search-form', [
                'fields' => [
                    [
                        'type' => 'select',
                        'name' => '状态',
                        'key' => 'state',
                        'value' => $state,
                        'collections' => [
                            ['unsubmit', __('states.unsubmit')],
                            ['reviewed', __('states.reviewed')],
                            ['unreviewd', __('states.unreviewd')],
                            ['disabled', __('states.disabled')],
                        ]
                    ],
                    [
                        'name' => __('attributes.user_id'),
                        'key' => 'userId',
                        'value' => $userId
                    ],
                    [
                        'name' => __('attributes.username'),
                        'key' => 'username',
                        'value' => $username
                    ],
                    [
                        'name' => __('attributes.phone'),
                        'key' => 'phone',
                        'value' => $phone
                    ],
                ]
            ])
            @component('partials.resource-list-table', [
                'resources' => $users,
                'columns' => [
                    [
                        'title' => __('attributes.user_id'),
                        'key' => 'id'
                    ],
                    [
                        'title' => __('attributes.username'),
                        'key' => 'username'
                    ],
                    [
                        'title' => 'Email',
                        'key' => 'email'
                    ],
                    [
                        'title' =>  __('attributes.phone'),
                        'key' => 'phone'
                    ],
                    [
                        'title' => __('attributes.name'),
                        'key' => 'name'
                    ],
                    [
                        'title' => __('attributes.discount_review_state'),
                        'render' => function($item) {
                            return $item->discountReviewState();
                        }
                    ],
                    [
                        'title' => __('dashboard.credit'),
                        'render' => function($item) {
                            return $item->credit;
                        }
                    ],
                    [
                        'title' => __('attributes.state'),
                        'html' => true,
                        'render' => function($item) {
                            if($item->state == 'unsubmit') {
                                return '<span class="label label-default">'. __('states.unsubmit') .'</span>';
                            } else if ($item->state == 'unreviewd') {
                                return '<span class="label label-warning">'. __('states.unreviewd') .'</span>';
                            } else if ($item->state == 'reviewed') {
                                return '<span class="label label-success">'. __('states.reviewed') . '</span>';
                            } else if ($item->state == 'disabled') {
                                return '<span class="label label-danger">'. __('states.disabled') . '</span>';
                            }
                        }
                    ],
                    [
                        'title' => __('dashboard.balance'),
                        'render' => function($item) {
                            return $item->balance;
                        }
                    ],
                ]
            ])
                @slot('actions')
                    @if(app('admin_permission_guard')->can('admin.users.login'))
                        <a class="ivu-btn ivu-btn-primary ivu-btn-small" target="_blank" href="{{ route('admin.users.login', ['id' => '$resourceId']) }}">{{ __('actions.enter-dashboard') }}</a>
                    @endif
                    @if(app('admin_permission_guard')->can('admin.users.showDiscounts'))
                        <a class="ivu-btn ivu-btn-primary ivu-btn-small" href="{{ route('admin.users.showDiscounts', ['id' => '$resourceId']) }}">{{ __('actions.discount-setting') }}</a>
                    @endif
                    @if(app('admin_permission_guard')->can('admin.users.reviewDiscounts'))
                        <a class="ivu-btn ivu-btn-primary ivu-btn-small" href="{{ route('admin.users.reviewDiscounts', ['id' => '$resourceId']) }}">{{ __('actions.review-discount') }}</a>
                    @endif
                    @if(app('admin_permission_guard')->can('admin.users.edit'))
                        <a class="ivu-btn ivu-btn-primary ivu-btn-small" href="{{ route('admin.users.edit', '$resourceId') }}">{{ __('actions.edit') }}</a>
                        {{-- <button class="ivu-btn ivu-btn-primary ivu-btn-small view-button"  data-show-url="{{ route('admin.users.show-change-state', ['id' => '$resourceId']) }}">{{ __('actions.change-state') }}</button> --}}
                    @endif
                @endslot
            @endcomponent
            @include('components.paginate', ['resource' => $users])
        @endcomponent
    @endcomponent
@endsection

@section('js')
    <script>
        $(function() {
            $(".view-button").click(function(e) {
                var button = $(this);
                button.attr('disabled', 'disabled');

                $.get($(this).data('show-url'), function(res) {
                    button.attr('disabled', false);
                    bootbox.dialog({
                        size: 'large',
                        title: '状态变更',
                        message: res
                    })
                });
            });
        });
    </script>
@endsection
