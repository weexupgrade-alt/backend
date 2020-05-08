@include('partials.show-model-table', [
    'instance' => $commodity,
    'attributes' => [
        'user_id',
        'barCode',
        'SKU',
        'commodityCategory' => $commodity->category()['chinese_name'],
        'declareChineseName',
        'declareEnglishName',
        'description',
        'declareValue',
        'weight',
        'height',
        'width',
        'length',
        'platformSKU',
        'hsCode',
        'provenance',
        'hasBattery' => $commodity->hasBattery ? '是' : '否',
        'state' => $commodity->state == 'enabled' ? '启用' : '禁用',
        'image' => $commodity->image ? '<img src="'. Storage::disk('qiniu')->getDriver()->downloadUrl($commodity->image) . '?imageView2/2/w/200/h/200' .'" />' : null,
        'url',
    ]
])