<!DOCTYPE HTML>
<html>
<head>
  <meta charset="utf-8">
  <link href="{{ mix('css/print.css') }}" rel="stylesheet">
  <title>至美通-打印服务</title>
  @yield('styles')
</head>
<body>
  <div class="print-control content no-print">
    <div class="row">
      @yield('print-control')
      <div class="col-sm-2">
        <button class="ant-btn ant-btn-primary" id="print">打印</button>
      </div>
    </div>
  </div>
  @yield('content')
  <script src='/js/jquery.min.js'></script>
  @yield('js')
  <script>
    $('#print').click(function() {
      window.print();
    });
  </script>
</body>
</html>
