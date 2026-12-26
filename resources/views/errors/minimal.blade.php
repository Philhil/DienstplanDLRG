{{-- Used by all error pages of Laravel. No layout, database or login here: it must work when those fail. --}}
@php
    //artisan down --render has no exception
    $code = isset($exception) ? $exception->getStatusCode() : 503;
    $texts = [
        401 => 'Bitte melde dich an.',
        402 => 'Dafür hast du keine Berechtigung.',
        403 => 'Dafür hast du keine Berechtigung.',
        404 => 'Diese Seite gibt es nicht (mehr).',
        419 => 'Die Seite war abgelaufen. Bitte versuche es noch einmal.',
        429 => 'Zu viele Anfragen. Bitte warte einen Moment.',
        503 => 'Der Dienstplan wird gerade gewartet. Bitte versuche es später noch einmal.',
    ];
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dienstplan - Fehler {{ $code }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; font-family: Roboto, Arial, sans-serif; background: #e9e9e9; color: #333; }
        main { margin: 16px; padding: 32px 24px; max-width: 360px; background: #fff; border-radius: 6px; text-align: center; box-shadow: 0 2px 10px rgba(0, 0, 0, .2); }
        p { font-size: 18px; line-height: 1.4; margin: 0 0 24px; }
        a { display: block; padding: 14px; border-radius: 4px; background: #E30613; color: #fff; text-decoration: none; font-size: 16px; }
        small { display: block; margin-top: 16px; color: #666; }
    </style>
</head>
<body>
<main>
    <p>{{ $texts[$code] ?? 'Da ist etwas schiefgelaufen. Bitte versuche es noch einmal.' }}</p>
    <a href="/">Zur Startseite</a>
    <small>Fehler {{ $code }}</small>
</main>
</body>
</html>
