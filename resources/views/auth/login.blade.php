@php $business = app(\App\Services\BusinessSettings::class)->get('business_name'); @endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · {{ $business }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-gradient-to-br from-teal-50 via-white to-sky-50 p-4">
    <div class="w-full max-w-sm">
        <div class="mb-8 text-center">
            <span class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-teal-600 text-white shadow-lg shadow-teal-600/20">
                <x-icon name="washing-machine" class="size-8" />
            </span>
            <h1 class="mt-4 text-2xl font-bold tracking-tight text-slate-900">{{ $business }}</h1>
            <p class="mt-1 text-sm text-slate-500">Sign in to manage your laundry</p>
        </div>

        <form method="POST" action="{{ route('login.store') }}" class="card space-y-5 p-6">
            @csrf

            <div>
                <label for="email" class="label">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="input">
                @error('email') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password" class="label">Password</label>
                <input id="password" name="password" type="password" required autocomplete="current-password" class="input">
                @error('password') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <label class="flex items-center gap-2 text-sm text-slate-600">
                <input type="checkbox" name="remember" class="size-4 rounded border-slate-300 text-teal-600 focus:ring-teal-500">
                Keep me signed in on this computer
            </label>

            <button type="submit" class="btn btn-primary btn-lg w-full">Sign in</button>
        </form>
    </div>
</body>
</html>
