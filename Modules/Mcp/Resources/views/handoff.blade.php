<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="referrer" content="no-referrer">
    <meta http-equiv="refresh" content="0; url={{ $callback }}">
    <title>Returning to {{ $name }}</title>
</head>
<body>
    <p>Returning to {{ $name }}…</p>
    <p>If this page stays open, <a href="{{ $callback }}" rel="noreferrer">continue to {{ $name }}</a>.</p>
</body>
</html>
