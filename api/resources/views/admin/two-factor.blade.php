<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Two-factor check · NEXORA Admin</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f6f7f9; color: #111827; display: grid; place-items: center; min-height: 100vh; margin: 0; }
        main { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 32px; width: min(360px, 90vw); }
        h1 { font-size: 20px; margin: 0 0 8px; }
        p { color: #4b5563; font-size: 14px; margin: 0 0 20px; }
        label { display: block; font-size: 14px; font-weight: 600; margin-bottom: 6px; }
        input { width: 100%; box-sizing: border-box; font-size: 18px; letter-spacing: .2em; padding: 10px 12px; border: 1px solid #d1d5db; border-radius: 8px; }
        button { margin-top: 16px; width: 100%; padding: 10px; font-size: 15px; font-weight: 600; color: #fff; background: #1d4ed8; border: 0; border-radius: 8px; cursor: pointer; }
        .error { color: #b91c1c; font-size: 14px; margin-top: 8px; }
    </style>
</head>
<body>
<main>
    <h1>Enter your code</h1>
    <p>Open your authenticator app and enter the 6-digit code for NEXORA Admin.</p>
    <form method="post" action="{{ route('admin.two-factor.verify') }}">
        @csrf
        <label for="code">Code</label>
        <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus required aria-describedby="code-error">
        @error('code')<div id="code-error" class="error" role="alert">{{ $message }}</div>@enderror
        <button type="submit">Continue</button>
    </form>
</main>
</body>
</html>
