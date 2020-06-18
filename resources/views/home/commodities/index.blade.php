@extends('layouts.home')

@section('content')
    @component('components.content-page')
        @slot('title')
            {{  $modelName . '' . __('actions.list')}}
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
                    ]
                ],
                'buttons' => [
                    [
                        'value' => __('commodities.export-product-information'),
                        'class' => 'export-button'
                    ],
                    [
                        'value' => __('commodities.print-label'),
                        'class' => 'print-button'
                    ],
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
                    'title' => 'ID',
                    'key' => 'id'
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
                        if ($item->state == 'enabled') {
                            return __('commodities.enable');
                        } else {
                            return __('commodities.disable');
                        }
                    }
                ],
                [
                    'title' => __('app.created-at'),
                    'key' => 'created_at'
                ],
                [
                    'title' => __('actions.actions'),
                    'html' => true,
                    'render' => function ($item) use($warehouseId) {
                        return view('home.commodities.actions', compact('item', 'warehouseId'));
                    }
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
            @endcomponent
            @include('components.paginate', ['resource' => $commodities])
        @endcomponent
    @endcomponent
@endsection

@section('js')
<script>
$(function() {
    $('.add-barcodes').click(function () {
        var href = $(this).attr('href');
        var id = $(this).attr('id');
        var html = '<div class="form-group">\n' +
            '\t<label for="bulk-count">补充条码(一行一个条码)</label>\n' +
            '\t<textarea class="form-control" rows="10" id="barcodes-text" placeholder="一行一个条码"></textarea>\n' +
            '</div>';
        bootbox.dialog({
            title: '增加大宗货物条码',
            onEscape: true,
            buttons: {
                confirm: {
                    label: '确认增加',
                    callback: function() {
                        var barcodes = $('#barcodes-text').val();

                        if (!barcodes) {
                            alert('请输入要增加的条码');
                            return false;
                        }

                        $.ajax({
                            method: 'POST',
                            url: href,
                            data: {
                                barcodes: barcodes,
                                commodity_id: id,
                            }
                        }).then(function(response) {
                            alert('添加成功');
                            window.location.reload();
                        }).catch(function() {
                            alert('添加失败');
                            window.location.reload();
                        });
                    }
                },
            },
            message: html,
        });
    });

    $('.change-to-bulk-commodity').click(function() {
        var href = $(this).attr('href');
        var bulkService = {{ $className == \App\BulkCommodity::class ? 'true' : 'false' }};
        var warehouseId = {{ $className == \App\BulkCommodity::class ? $warehouseId : \Auth::user()->default_warehouse }};

        var html = '<div class="form-group">\n' +
            '\t<label for="bulk-count">数量</label>\n' +
            '\t<input type="text" class="form-control" id="bulk-count" placeholder="数量">\n' +
            '</div>';
        if (!bulkService) {
            html += '<div class="form-group">\n' +
                '\t<label for="bulk-new-barcode">大宗条码</label>\n' +
                '\t<input type="text" class="form-control" id="bulk-new-barcode" placeholder="大宗条码">\n' +
                '</div>\n' +
                '\n';
        }
        bootbox.dialog({
            title: bulkService ? "转换为一般货物" : "转换为大宗货物",
            onEscape: true,
            buttons: {
                confirm: {
                    label: '确认转换',
                    className: 'ant-btn ant-btn-primary',
                    callback: function() {
                        var newBarCode = $("#bulk-new-barcode").val();
                        var count = $("#bulk-count").val();

                        if (!newBarCode && !bulkService) {
                            alert('请输入大宗条码');
                            return false;
                        }

                        if (!count) {
                            alert('请输入要转换的数量');
                            return false;
                        }

                        $.ajax({
                            method: 'PATCH',
                            url: href,
                            data: {
                                newBarCode: newBarCode,
                                count: count,
                                warehouseId: warehouseId,
                            }
                        }).then(function(response) {
                            alert('转换成功');
                            window.location.reload();
                        }).catch(function() {
                            window.location.reload();
                        });
                    }
                },
            },
            message: html,
        });

    });

    function calFee(weight, hasBattery) {
         if (weight <= 6800) {
             if (hasBattery) {
                 return 0.5;
             }
             return 0;
         }

        if (6800 < weight && weight <= 13600) {

            if (hasBattery) {
                return 0.2 + 1;
            }

            return 0.2;
        }

        if (13600 < weight && weight <= 22670) {

            if (hasBattery) {
                return 0.5 + 1.5;
            }

            return 0.5;
        }

        if (22670 < weight && weight <= 31750) {

            if (hasBattery) {
                return 1 + 2;
            }

            return 1;
        }

        if (weight > 31750) {

            if (hasBattery) {
                return 5 + 10;
            }

            return 5;
        }
    }
    $('.discard-bulk-commodity').click(function() {
        var href = $(this).attr('href');
        var barCode = $(this).data('barcode');
        var storage_count  = $(this).data('storage-count');
        var hasBattery = $(this).data('hasBattery');
        var size = parseInt($(this).data('size'));
        var weight = parseInt($(this).data('weight'));


        //费用计算
        var fee = 0;
        if (size < 75) {
            fee = 0.1;
        }

        if (75 <= size && size <= 130) {

            fee = 0.3;

        }

        if (size > 130) {
            fee = 2;
        }

        fee = fee + calFee(weight, hasBattery);
        var html = '<div class="form-group">\n' +
            '\t<label for="bulk-count">库存</label>\n' +
            '\t'+storage_count+'\n' +
            '</div>';

        html += '<div class="form-group">\n' +
            '\t<label for="bulk-count">数量</label>\n' +
            '\t<input type="text" class="form-control" id="bulk-count" placeholder="数量">\n' +
            '</div>';

        bootbox.dialog({
            title:  "弃置商品",
            onEscape: true,
            buttons: {
                confirm: {
                    label: '确认弃置',
                    className: 'ant-btn ant-btn-primary',
                    callback: function() {
                        var count = $("#bulk-count").val();

                        if (!count) {
                            alert('请输入要转换的数量');
                            return false;
                        }
                        fee  = fee * parseInt(count);
                        var r=confirm("销毁"+count+"个"+barCode+"，处理费用:"+fee.toFixed(1)+"，请确认。");
                        if (r==true)
                        {

                            $.ajax({
                                method: 'PATCH',
                                url: href,
                                data: {
                                    count: count,
                                }
                            }).then(function(response) {
                               window.location.reload();
                            }).catch(function() {
                                //window.location.reload();
                            });
                        }

                    }
                },
            },
            message: html,
        });

    });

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

  $('button.print-button').click(function() {
    var ids = $.map($('.commodity-checkbox:checked'), function(checkbox){
      return $(checkbox).data('commodity-id');
    });

    if(ids.length == 0) {
      alert('请选择要打印的产品');
      return;
    }

    var url = "{{ route($routeNameSpace . '.print') }}";
    bootbox.prompt({
        size: 'small',
        title: '请输入打印数量',
        inputType: 'number',
        value: 1,
        callback: function(result){
          if(result == null) {
            return;
          }
          var nums = parseInt(result);
          if(isNaN(nums)) {
            alert('请输入数字');
          }else if(nums < 1) {
            alert('无效的打印数量');
          }

          var params = {
            ids: ids,
            nums: nums
          };

          window.open(url + '?' + $.param(params));
        }
      });
  });
})

</script>
@endsection
