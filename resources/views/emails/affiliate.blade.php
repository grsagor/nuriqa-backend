<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $subjectLine }}</title>
</head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #594545; max-width: 600px; margin: 0 auto; padding: 20px;">
    <div style="background-color: #594545; color: #faf7f3; padding: 20px; border-radius: 8px 8px 0 0; text-align: center;">
        <h1 style="margin: 0; font-size: 22px;">{{ $subjectLine }}</h1>
    </div>
    <div style="background-color: #faf7f3; padding: 20px; border: 1px solid #e5dad5; border-top: none; border-radius: 0 0 8px 8px;">
        <p>Hello {{ $name ?: 'there' }},</p>
        @if($highlight)
            <p style="font-size: 28px; font-weight: bold; letter-spacing: 4px; text-align: center;">{{ $highlight }}</p>
        @endif
        @foreach($lines as $line)
            <p>{{ $line }}</p>
        @endforeach
        <p style="color: #815b5b; font-size: 12px; text-align: center;">This is an automated message from {{ config('app.name') }}.</p>
    </div>
</body>
</html>
