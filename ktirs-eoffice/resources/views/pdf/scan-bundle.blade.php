<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
    @page { margin: 8mm; }
    body { margin: 0; }
    .page { text-align: center; page-break-after: always; }
    .page:last-child { page-break-after: auto; }
    img { max-width: 194mm; max-height: 279mm; }
</style>
</head>
<body>
@foreach($pages as $src)
    <div class="page"><img src="{{ $src }}" alt=""></div>
@endforeach
</body>
</html>
