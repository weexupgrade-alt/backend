<div class="table-responsive">
    <table class="table table-striped table-bordered">
        <thead>
                <tr>
                    <th>{{ trans('warehouse-commodities.barcode') }}</th>
                    <th>SKU</th>
                    <th>{{ __('commodities.category') }}</th>
                    <th>{{ trans('warehouse-commodities.chinese-name') }}</th>
                    <th>{{ trans('warehouse-commodities.english-name') }}</th>
                    <th>{{ trans('warehouse-commodities.in-stock-quantity') }}</th>
                    <th>{{ trans('warehouse-commodities.shipping-quantity') }}</th>
                    <th>{{ trans('warehouse-commodities.out-of-stock-quantity') }}</th>
                </tr>
        </thead>
        <tbody>
                @foreach($resources AS $item)
                    <tr>
                        <td>{{ $item->barCode }}</td>
                        <td>{{ $item->SKU }}</td>
                        <td>
                            <?php
                            $category = collect(config('commodity_categories'))->filter(function ($category) use ($item) {
                                return  $category['id'] == $item->category_id;
                            })->first();

                            if ($category) {
                                echo $category['chinese_name'];
                            } else {
                                echo '';
                            }

                            ?>
                        </td>
                        <td>{{ $item->declareChineseName }}</td>
                        <td>{{ $item->declareEnglishName }}</td>
                        <td>{{ $item->totalCount() }}</td>
                        <td>{{ $item->shippingCount() }}</td>
                        <td>
                            @if ($item->totalCount() - $item->need_count < 0)
                               {{   $item->totalCount() - $item->need_count }}
                            @endif
                        </td>

                    </tr>
                @endforeach
        </tbody>
    </table>
</div>