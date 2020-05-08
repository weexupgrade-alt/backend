<div class="table-responsive">
    <table class="table table-striped table-bordered">
        <thead>
        <tr>
            <th>{{ __('commodities.barcode') }}</th>
            <th>SKU</th>
            <th>{{ __('commodities.category') }}</th>
            <th>{{ __('commodities.english-name') }}</th>
            <th>{{ __('commodities.chinese-name') }}</th>
            <th>{{ __('commodities.status')}}</th>
            <th>{{ __('attributes.storage count')}}</th>
        </tr>
        </thead>
        <tbody>
        @foreach($commodities AS $item)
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
                <td>{{ __('states.' . $item->state) }}</td>
                <td>{{ $item->storage_count }}</td>


            </tr>
        @endforeach
        </tbody>
    </table>
</div>