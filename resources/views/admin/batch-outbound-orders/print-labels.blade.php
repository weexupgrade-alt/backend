@extends('layouts.print')

@section('content')
    @foreach ($orders as $order)
      <div class="label">
        <img src="{{ $order->label_image_url }}" / >
      </div>
    @endforeach
@endsection
