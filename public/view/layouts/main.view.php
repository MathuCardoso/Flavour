<!DOCTYPE html>
<html lang="{{ applang() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }}</title>
    <link rel="stylesheet" href="{{ css('main') }}">
    {{  renderCss($css)  }}
</head>
<body>

    @slot

    {{  renderJs($js)  }}
</body>
</html>