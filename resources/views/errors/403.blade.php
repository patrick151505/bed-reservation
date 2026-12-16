<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>No access · {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/ikf.png') }}">
    <link href="https://fonts.bunny.net/css?family=poppins:400,500,600" rel="stylesheet" />
    @vite(['resources/css/app.css'])
</head>
<body class="grid min-h-screen place-items-center bg-canvas p-6 font-sans text-ink antialiased">
    <div class="card max-w-md text-center">
        <img src="{{ asset('images/ikf.png') }}" alt="IKF" class="mx-auto h-12">
        <h1 class="mt-5 text-xl font-semibold">You don't have access to this page</h1>
        <p class="mt-2 text-sm text-muted">
            @auth
                Your role is <b class="text-ink">{{ auth()->user()->roleLabel() }}</b>. Ask an admin if you need access.
            @else
                {{ $exception?->getMessage() ?: 'Access denied.' }}
            @endauth
        </p>
        <a href="{{ url('/dashboard') }}" class="btn-primary mt-6">Back to dashboard</a>
    </div>
</body>
</html>
