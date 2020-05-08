@extends('layouts.admin')

@section('content')
    @component('components.content-page')
        @slot('title')
          {{ __('menu.commodity_manager') }}
        @endslot

        @slot('totalcount')
          {{ $commodities->total() }}
        @endslot

        @component('components.box')
            <?php
                $categories = [];
                foreach(config('commodity_categories') as $category){
                    $categories[] = [$category['id'], ($category['chinese_name']."(".$category['english_name'].")")];
                }
            ?>
            @include('components.search-form', [
                'fields' => [
                    [
                        'type' => 'select',
                        'name' => '分类',
                        'key' => 'categoryId',
                        'value' => $categoryId,
                        'collections' => $categories
                    ],
                    [
                        'name' => __('commodities.barcode') . '/SKU',
                        'key' => 'barCode',
                        'value' => $barCode
                    ],
                    [
                        'name' => __('commodities.name'),
                        'key' => 'name',
                        'value' => $name
                    ],
                    [
                        'name' => __('attributes.user_id'),
                        'key' => 'userId',
                        'value' => $userId
                    ],
                ],
                'buttons' => [
                    [
                        'value' => __('commodities.export-product-information'),
                        'class' => 'export-button',
                        'enable' => app('admin_permission_guard')->can(Route::currentRouteName().".export-excel", $warehouseId)
                    ]
                ]
            ])
            <?php
            $columns = [
                [
                    'title' => '<input type="checkbox" id="check-all">',
                    'html' => true,
                    'render' => function ($item) {
                        return '<input class="commodity-checkbox" type="checkbox" data-commodity-id="'. $item->id .'">';
                    }
                ],
                [
                    'title' => __('commodities.photo'),
                    'html' => true,
                    'render' => function ($item) {
                        if ($item->imageUrl) {
                            return "<div style='text-align:center'><img src='{$item->imageUrl}?imageView2/2/w/100/h/80' /></div>";
                        }
                    }
                ],
                [
                    'title' => __('commodities.barcode'),
                    'key' => 'barCode'
                ],
                [
                    'title' => __('attributes.user_id'),
                    'key' => 'user_id'
                ],
                [
                    'title' => 'SKU',
                    'key' => 'SKU'
                ],
                [
                    'title' => __('commodities.category'),
                    'render' => function ($item) {
                        $category = collect(config('commodity_categories'))->filter(function ($category) use ($item) {
                            return $category['id'] == $item->category_id;
                        })->first();

                        if ($category) {
                            return $category['chinese_name'];
                        } else {
                            return '';
                        }
                    }
                ],
                [
                    'title' => __('commodities.chinese-name'),
                    'key' => 'declareChineseName'
                ],
                [
                    'title' => __('commodities.english-name'),
                    'key' => 'declareEnglishName'
                ],
                [
                    'title' => __('commodities.weight'),
                    'key' => 'weight'
                ],
                [
                    'title' => __('commodities.status'),
                    'render' => function ($item) {
                        return __('states.' . $item->state);
                    }
                ],
                [
                    'title' => __('app.created-at'),
                    'key' => 'created_at'
                ]
            ];

            if (\Schema::hasColumn($model->getTable(), 'storage_count')) {
                $columns[] = [
                    'title' => '库存',
                    'render' => function ($item) use($warehouseId) {
                        return $item->storageCountByWarehouseId($warehouseId);
                    }
                ];
            }
            ?>
            @component('partials.resource-list-table', [
               'resources' => $commodities,
               'columns' => $columns
            ])
                @slot('actions')
                    @if(app('admin_permission_guard')->can('admin.commodities.edit'))
                        <a class="ivu-btn ivu-btn-primary ivu-btn-small" href="{{ route($routeNameSpace . '.edit', '$resourceId') }}">{{ __('actions.edit') }}</a>
                    @endif
                    <a class="ivu-btn ivu-btn-primary ivu-btn-small" href="{{ route($routeNameSpace . '.show', '$resourceId') }}">{{ __('actions.show') }}</a>
                @endslot
            @endcomponent
            @include('components.paginate', ['resource' => $commodities])
        @endcomponent
    @endcomponent
@endsection

@section('js')
    <script>
        $(function() {
            $('#check-all').change(function(e) {
                var checked = e.target.checked;
                if(checked) {
                    $('.commodity-checkbox').prop('checked', true);
                }else {
                    $('.commodity-checkbox').prop('checked', false);
                }
            });

            $("button.export-button").click(function () {
                var url = window.location.href;
                var newUrl = updateQueryStringParameter(url, 'exportExcel', 'true');
                var ids = $.map($('.commodity-checkbox:checked'), function(checkbox){
                    return $(checkbox).data('commodity-id');
                });
                newUrl = updateQueryStringParameter(newUrl, 'ids', ids);
                window.open(newUrl);
            });
        });
    </script>
@endsection