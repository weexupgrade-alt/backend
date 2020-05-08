<CustomsInfo>
    <ContentsType>Other</ContentsType>
    <ContentsExplanation>N/A</ContentsExplanation>
    <CustomsItems>
        @foreach($items as $item)
            <CustomsItem>
                <Description>{{ $item->commodity->description ?? 'N/A' }}</Description>
                <Quantity> {{ $item->count }}</Quantity>
                <Weight>{{ $item->commodity->weightOz() }}</Weight>
                <Value>{{ $item->commodity->declareValue }}</Value>
                <CountryOfOrigin>US</CountryOfOrigin>
                <ItemCode>{{ $item->commodity->SKU }}</ItemCode>
                @if($item->commodity->hsCode)
                    <HSTariffNumber>{{ $item->commodity->hsCode }}</HSTariffNumber>
                @endif
            </CustomsItem>
        @endforeach
    </CustomsItems>
</CustomsInfo>