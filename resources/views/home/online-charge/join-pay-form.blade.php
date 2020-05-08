<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Redirecting...</title>
<body>
<p>Redirecting...</p>
<form action="{{ $url }}" method="post" id="form">
    @foreach($params as $key => $value)
        <input name="{{ $key }}" value="{{ $value }}" type="hidden" />
    @endforeach
</form>
<script>
    document.getElementById("form").submit();
</script>
</body>
</html>