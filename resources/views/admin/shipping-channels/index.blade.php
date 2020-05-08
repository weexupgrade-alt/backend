@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('menu.channel-setting')])
        @component('components.box')
            @component('partials.resource-list-table', [
                'resources' => $channels,
                'columns' => [
                    [
                        'title' => 'Code',
                        'render' => function($item) {
                            return $item->id;
                        }
                    ],
                    [
                        'title' => __('渠道中文名称'),
                        'render' => function($item) {
                            return $item->chinese_name;
                        }
                    ],
                    [
                        'title' => __('渠道英文名称'),
                        'render' => function($item) {
                            return $item->english_name;
                        }
                    ]
                ],
            ])
                @slot('actions')
                    <a class="ivu-btn ivu-btn-primary ivu-btn-small" href="{{ route('admin.shipping-channels.edit', '$resourceId') }}">{{ __('actions.edit') }}</a>
                @endslot
            @endcomponent
        @endcomponent
    @endcomponent
@endsection
