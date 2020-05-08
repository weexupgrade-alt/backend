@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => '退货库存'])
        @component('components.box')
            @include('components.search-form', [
                'fields' => [
                    [
                        'name' => '储位',
                        'key' => 'container_id',
                        'value' => $containerId,
                    ]
                ],
                'buttons' => [
                    [
                        'value'=>'删除',
                        'class' => 'delete-button',
                    ]
                ],
             ])
            @include('partials.resource-list-table', [
                'resources' => $trackings,
                'columns' => [
                    [
                        'title' => '<input type="checkbox" id="check-all">',
                        'html' => true,
                        'render' => function($tracking) {
                            return '<input class="plan-checkbox" type="checkbox" data-commodity-id="'. $tracking->id .'">';
                        }
                    ],
                    [
                        'title' => 'tracking',
                        'render' => function($tracking) {
                            return $tracking->tracking_no;
                        }
                    ],
                    [
                        'title' => 'SKU',
                        'render' => function($tracking) {
                            $items = $tracking->items;
                            foreach ($items AS $item) {
                                echo $item->commodity->SKU . "<br /><br />";
                            }
                        }
                    ],
                    [
                        'title' => '条码',
                        'render' => function($tracking) {
                            $items = $tracking->items;
                            foreach ($items AS $item) {
                                echo $item->commodity->barCode . "<br /><br />";
                            }
                        }
                    ],
                    [
                        'title' => '数量',
                        'render' => function($tracking) {
                            $items = $tracking->items;
                            foreach ($items AS $item) {
                                echo $item->mounted_count . "<br /><br />";
                            }
                        }
                    ],
                    [
                      'title' => __('actions.actions'),
                      'html' => true,
                      'render' => function($tracking) {
                          return "<a class='ivu-btn ivu-btn-primary ivu-btn-small' href='warehousestorage/retun-plan-delete?ids={$tracking->id}'>删除</a>";
                      }
                    ]
                ]
            ])
        @endcomponent
        @include('components.paginate', ['resource' => $trackings])
    @endcomponent
@endsection
@section('js')
    <script>
        $(function() {
            $('#check-all').change(function(e) {
                var checked = e.target.checked;
                if(checked) {
                    $('.plan-checkbox').prop('checked', true);
                }else {
                    $('.plan-checkbox').prop('checked', false);
                }
            });

            $("button.delete-button").click(function () {
                var url = 'warehousestorage/retun-plan-delete?ids=';
                var ids = $.map($('.plan-checkbox:checked'), function(checkbox){
                    return $(checkbox).data('commodity-id');
                });
                newUrl = updateQueryStringParameter(url, 'ids', ids);
                window.location.href=newUrl;
            });
        })

    </script>
@endsection