<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SST Ventures OS — FlowOS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="{{ asset('assets/js/theme-init.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('assets/css/theme.css') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        .flowos-welcome {
            min-height: 100dvh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: max(24px, env(safe-area-inset-top)) 24px max(24px, env(safe-area-inset-bottom));
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            background: var(--bg);
            color: var(--text);
        }
        .flowos-welcome__inner {
            width: 100%;
            max-width: 420px;
        }
        .flowos-welcome__card {
            border-radius: 20px;
            border: 1px solid var(--border);
            background: var(--surface);
            padding: 2rem 1.75rem;
            box-shadow: 0 24px 48px rgba(0, 0, 0, 0.2);
        }
        .flowos-welcome__brand {
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: var(--muted);
            margin-bottom: 0.35rem;
        }
        .flowos-welcome__title {
            font-size: 1.5rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            line-height: 1.2;
            margin-bottom: 0.5rem;
        }
        .flowos-welcome__lead {
            font-size: 0.875rem;
            line-height: 1.55;
            color: var(--muted);
            margin-bottom: 1.5rem;
        }
        .flowos-welcome__actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
        }
        .flowos-welcome__btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.75rem 1.25rem;
            border-radius: 10px;
            font-size: 0.875rem;
            font-weight: 700;
            text-decoration: none;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .flowos-welcome__btn--primary {
            background: linear-gradient(135deg, var(--accent-secondary), var(--accent));
            color: var(--on-accent);
            border: none;
            box-shadow: 0 4px 24px var(--accent-bg);
        }
        .flowos-welcome__btn--primary:hover {
            transform: translateY(-1px);
        }
        .flowos-welcome__btn--ghost {
            border: 1px solid var(--border);
            color: var(--text);
            background: transparent;
        }
        .flowos-welcome__btn--ghost:hover {
            border-color: var(--accent);
            color: var(--accent);
        }
    </style>
</head>
<body>
    <div class="flowos-welcome">
        <div class="flowos-welcome__inner">
            <div class="flowos-welcome__card">
                <p class="flowos-welcome__brand">SST Greenchip Solutions</p>
                <h1 class="flowos-welcome__title">SST Ventures OS</h1>
                <p class="flowos-welcome__lead">
                    Jobs, customers, invoices, and operations in one place. Sign in to open your workspace.
                </p>
                <div class="flowos-welcome__actions">
                    <a class="flowos-welcome__btn flowos-welcome__btn--primary" href="{{ route('login') }}">Sign in</a>
                    <a class="flowos-welcome__btn flowos-welcome__btn--ghost" href="{{ route('password.request') }}">Forgot password</a>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
