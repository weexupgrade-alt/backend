@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => '数据统计'])
        @component('components.box')
            @component('components.panel', ['title' => '平均销量'])
                <div class="nav-tabs-custom">
                    <ul class="nav nav-tabs">
                        <li role="presentation" @if($type == 'bulk') class="active" @endif>
                            <a href="/home/statistical-data?type=bulk">大宗</a>
                        </li>
                        <li role="presentation"  @if($type !== 'bulk') class="active" @endif>
                            <a href="/home/statistical-data?type=commodity">小包</a>
                        </li>
                    </ul>
                </div>
                <form class="form-inline" style="margin-bottom: 10px;">
                    <div class="form-group">
                        <input type="text" class="form-control" placeholder="barCode"
                               name="barCode" value="{{ $barCode }}">
                        <input type="text" class="form-control" placeholder="SKU"
                               name="sku" value="{{ $sku }}">
                    </div>
                    <input type="hidden" value="commit" name="commit"/>
                    <input type="hidden" value="{{$type}}" name="type"/>
                    <div class="form-group">
                        <button class="btn btn-primary">{{ __('actions.search') }}</button>
                    </div>
                </form>
                @component('partials.resource-list-table', [
                    'resources' => $data,
                    'columns' => [
                        [
                            'title' => 'SKU',
                            'render' => function($item) {
                                return $item['sku'];
                            }
                        ],
                        [
                            'title' => 'barCode',
                            'render' => function($item) {
                                return $item['barcode'];
                            }
                        ],
                        [
                            'title' => '过去一周',
                            'render' => function($item) {
                                return $item['week'];
                            }
                        ],
                        [
                            'title' => '过去两周',
                            'render' => function($item) {
                                return $item['twoweek'];
                            }
                        ],
                        [
                            'title' => '过去四周',
                            'render' => function($item) {
                                return $item['month'];
                            }
                        ],
                        [
                            'title' => '过去一年',
                            'render' => function($item) {
                                return $item['year'];
                            }
                        ],
                        [
                            'title' => '库龄(天)',
                            'render' => function($item) {
                                if($item['age'] > 1) {
                                   return number_format($item['age'], 1);
                                } else {
                                    return ceil($item['age']);
                                }
                            }
                        ],
                        [
                            'title' => '本周销量',
                            'render' => function($item) {
                                return $item['weekTotal'];
                            }
                        ],
                                            [
                            'title' => '上周销量',
                            'render' => function($item) {
                                return $item['lastWeekTotal'];
                            }
                        ],
                        [
                            'title' => '本月销量',
                            'render' => function($item) {
                                return $item['monthTotal'];
                            }
                        ],
                                            [
                            'title' => '上月销量',
                            'render' => function($item) {
                                return $item['premonthTotal'];
                            }
                        ],
                                            [
                            'title' => '状态',
                            'render' => function($item) {
                                if($item['status'] == 1) {
                                    return '滞销';
                                }else {
                                    return '正常';
                                }
                            }
                        ],
                                            [
                            'title' => '最近一次出库时间',
                            'render' => function($item) {
                                return $item['ctime'];
                            }
                        ],
                                            [
                            'title' => '库存',
                            'render' => function($item) {
                                return $item['storage_count'];
                            }
                        ],
                    ]
                ])
                @endcomponent
            @endcomponent

            @component('components.panel', ['title' => '销量对比'])
                @component('components.panel', ['title' => '周销量上升最快'])
                    @if (isset($increaseArr['week']))
                        @component('partials.resource-list-table',  [
                            'resources' => $increaseArr['week'],
                            'columns' => [
                                [
                                    'title' => 'barCode',
                                    'render' => function($item) {
                                        return $item['barcode'];
                                    }
                                ],
                                [
                                    'title' => '本周',
                                    'render' => function($item) {
                                        return $item['weekTotal'];
                                    }
                                ],
                                [
                                    'title' => '上周',
                                    'render' => function($item) {
                                        return $item['lastWeekTotal'];
                                    }
                                ],
                                [
                                    'title' => '数量',
                                    'render' => function($item) {
                                        return $item['week_change'];
                                    }
                                ],
                                [
                                    'title' => '百分比',
                                    'render' => function($item) {
                                        return $item['week_ratio'] * 100 . "%";
                                    }
                                ]
                            ]
                        ])
                        @endcomponent
                    @endif
                @endcomponent

                @component('components.panel', ['title' => '月销量上升最快'])
                    @if (isset($increaseArr['month']))
                        @component('partials.resource-list-table',  [
                            'resources' => $increaseArr['month'],
                            'columns' => [
                                [
                                    'title' => 'barCode',
                                    'render' => function($item) {
                                        return $item['barcode'];
                                    }
                                ],
                                [
                                    'title' => '本月',
                                    'render' => function($item) {
                                        return $item['monthTotal'];
                                    }
                                ],
                                [
                                    'title' => '上月',
                                    'render' => function($item) {
                                        return $item['premonthTotal'];
                                    }
                                ],
                                [
                                    'title' => '数量',
                                    'render' => function($item) {
                                        return $item['month_change'];
                                    }
                                ],
                                [
                                    'title' => '百分比',
                                    'render' => function($item) {
                                        return $item['month_ratio'] * 100 . "%";
                                    }
                                ]
                            ]
                        ])
                        @endcomponent
                    @endif
                @endcomponent

                @component('components.panel', ['title' => '周销量下降最快'])
                    @if (isset($reduceArr['week']))
                        @component('partials.resource-list-table',  [
                        'resources' => $reduceArr['week'],
                         'columns' => [
                            [
                                'title' => 'barCode',
                                'render' => function($item) {
                                    return $item['barcode'];
                                }
                            ],
                            [
                                'title' => '本周',
                                'render' => function($item) {
                                    return $item['weekTotal'];
                                }
                            ],
                            [
                                'title' => '上周',
                                'render' => function($item) {
                                    return $item['lastWeekTotal'];
                                }
                            ],
                            [
                                'title' => '数量',
                                'render' => function($item) {
                                    return $item['week_ratio'];
                                }
                            ],
                            [
                                'title' => '百分比',
                                'render' => function($item) {
                                    return $item['week_ratio'] * 100 . "%";
                                }
                            ]
                        ]
                    ])
                        @endcomponent
                    @endif
                @endcomponent

                @component('components.panel', ['title' => '月销量下降最快'])
                    @if (isset($reduceArr['month']))
                        @component('partials.resource-list-table',  [
                        'resources' => $reduceArr['month'],
                        'columns' => [
                            [
                                'title' => 'barCode',
                                'render' => function($item) {
                                    return $item['barcode'];
                                }
                            ],
                            [
                                'title' => '本月',
                                'render' => function($item) {
                                    return $item['monthTotal'];
                                }
                            ],
                            [
                                'title' => '上月',
                                'render' => function($item) {
                                    return $item['premonthTotal'];
                                }
                            ],
        [
                                'title' => '数量',
                                'render' => function($item) {
                                    return $item['month_change'];
                                }
                            ],
                            [
                                'title' => '百分比',
                                'render' => function($item) {
                                    return $item['month_ratio'] * 100 . "%";
                                }
                            ]
                        ]
                    ])
                        @endcomponent
                    @endif
                @endcomponent
            @endcomponent
        @endcomponent
    @endcomponent
@endsection