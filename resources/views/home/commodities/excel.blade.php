<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />

<table>
    <tr>
        @foreach(config('batch-upload.' . \App\Commodity::class)['columns'] as $column)
            <td width="15">{{ __('validation.attributes.' . $column) }}</td>
        @endforeach
    </tr>
</table>