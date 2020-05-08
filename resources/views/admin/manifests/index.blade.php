@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => 'Manifests'])
        @component('components.box')
            <a data-disable-with="获取中" data-method="POST" href="{{ route('admin.manifests.store') }}" class="btn btn-primary">{{ __('生成当前Manifest') }}</a>

            <div style="margin-top: 10px;"></div>
            @component('partials.resource-list-table', [
                'resources' => $resources,
                'columns' => [
                    [
                        'title' => 'ID',
                        'key' => 'id',
                    ],
                    [
                        'title' => __('app.created-at'),
                        'key' => 'created_at'
                    ],
                    [
                        'title' => 'DHL Domestic manifest',
                        'html' => true,
                        'render' => function($item) {
                            if(is_null($item->domestic_url)) {
                                return 'None';
                            }

                            return "<a target='_blank' href='{$item->domestic_url}'>Domestic manifest</a>";
                        }
                    ],
                    [
                        'title' => 'DHL International manifest',
                        'html' => true,
                        'render' => function($item) {
                            if(is_null($item->international_url)) {
                                return 'None';
                            }

                            return "<a target='_blank' href='{$item->international_url}'>International manifest</a>";
                        }
                    ],
                    [
                        'title' => 'OSM manifest',
                        'html' => true,
                        'render' => function($item) {
                            if(is_null($item->osm_url)) {
                                return 'None';
                            }

                            return "<a target='_blank' href='{$item->osm_url}'>OSM manifest</a>";
                        }
                    ]
                ]
            ])
            @endcomponent
        @endcomponent
    @endcomponent
@endsection