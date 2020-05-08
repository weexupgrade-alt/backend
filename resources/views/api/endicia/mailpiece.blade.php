<MailpieceDimensions>
    <Length>{{ (new \App\DimensionConverter($order->length, 'cm'))->getDimensionInUnit('in')  }}</Length>
    <Width>{{ (new \App\DimensionConverter($order->width, 'cm'))->getDimensionInUnit('in') }}</Width>
    <Height>{{ (new \App\DimensionConverter($order->height, 'cm'))->getDimensionInUnit('in') }}</Height>
</MailpieceDimensions>