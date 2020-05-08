@extends('api.endicia.requestLayout')

@section('content')
  <GetPostageLabel xmlns="www.envmgr.com/LabelService">
    {!! $labelRequestXml !!}
  </GetPostageLabel>
@endsection
