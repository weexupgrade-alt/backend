@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => '退货库存'])
        @component('components.box')
            @include('components.search-form', [
                'fields' => [
                    [
                        'name' => __('attributes.user_id'),
                        'key' => 'user_id',
                        'value' => $userId
                    ],
                    [
                        'name' => 'SKU/' . __('commodities.barcode'),
                        'key' => 'entry_id',
                        'value' => $entryId,
                    ],
                    [
                        'name' => '跟踪号',
                        'key' => 'tracking',
                        'value' => $tracking,
                    ],
                    [
                        'name' => '储位',
                        'key' => 'container_id',
                        'value' => $containerId,
                    ],
                ],
            ])
            @include('partials.resource-list-table', [
                'resources' => $items,
                'columns' => [
                    [
                        'title' => '客户ID',
                        'render' => function($item) {
                            return $item->user_id;
                        }
                    ],
                    [
                        'title' => '商品条码',
                        'render' => function($item) {
                            return $item->barCode;
                        }
                    ],
                    [
                        'title' => '商品SKU',
                        'render' => function($item) {
                            return $item->SKU;
                        }
                    ],
                    [
                        'title' => '库存信息',
                        'html' => true,
                        'render' => function($item) use($commodityTotal){
                            Redis::del('commodity_total_' . \Auth::user()->id);
                            return view('partials.resource-list-table', [
                                'resources' => $item->storageItems,
                                'columns' => [
                                    [
                                        'title' => 'Tracking',
                                        'render' => function($boxItem) {
                                            return $boxItem['tracking_no'];
                                        }
                                    ],
                                    [
                                        'title' => '储位',
                                        'html' => true,
                                        'render' => function($boxItem) use($commodityTotal) {
                                            if (Redis::exists('commodity_total_' . \Auth::user()->id)) {
                                                $commodityTotal = Redis::get('commodity_total_' . \Auth::user()->id);
                                            }
                                            if ($commodityTotal > 0) {
                                                if ($commodityTotal > $boxItem['mounted_count']) {
                                                    $commodityTotal = $commodityTotal - $boxItem['mounted_count'];
                                                    Redis::set('commodity_total_' . \Auth::user()->id, $commodityTotal);
                                                    return '<span class="label label-danger">' . $boxItem['container_id'].'</span>';
                                                } else {
                                                    $commodityTotal = $commodityTotal - $boxItem['mounted_count'];
                                                    Redis::set('commodity_total_' . \Auth::user()->id, $commodityTotal);
                                                    return '<span class="label label-warning">' . $boxItem['container_id'].'</span>';
                                                }
                                            } else {
                                                return $boxItem['container_id'];
                                            }
                                        }
                                    ],
                                    [
                                        'title' => '数量',
                                        'render' => function($boxItem) {
                                            return $boxItem['mounted_count'];
                                        }
                                    ]
                                ]
                            ]);
                        }
                    ]
                ]
            ])
            @include('components.paginate', ['resource' => $items])
        @endcomponent
    @endcomponent
@endsection