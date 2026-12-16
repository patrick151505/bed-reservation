<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Too many requests · {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/ikf.png') }}">
    <link href="https://fonts.bunny.net/css?family=poppins:400,500,600" rel="stylesheet" />
    @vite(['resources/css/app.css'])
</head>
<body class="grid min-h-screen place-items-center bg-canvas p-6 font-sans text-ink antialiased">
    @php $wait = (int) ($seconds ?? 60); @endphp
    <div class="card max-w-md text-center">
        <img src="{{ asset('images/ikf.png') }}" alt="IKF" class="mx-auto h-12">
        <h1 class="mt-5 text-xl font-semibold">Slow down a little</h1>
        <p class="mt-2 text-sm text-muted">
            Too many requests in a short time. Please wait
            <b class="text-ink">{{ $wait }} {{ \Illuminate\Support\Str::plural('second', $wait) }}</b> and try again.
        </p>
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/dashboard') }}" class="btn-primary mt-6">Go back</a>
    </div>
</body>
</html>
