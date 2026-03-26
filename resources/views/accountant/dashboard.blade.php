<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accountant — FlowOS</title>
    <script src="{{ asset('assets/js/theme-init.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('assets/css/theme.css') }}">
</head>
<body>
    <main>
        <p><strong>{{ auth()->user()->name }}</strong> · {{ auth()->user()->role }}</p>
        <p>Accountant workspace (replace with migrated accountant dash).</p>
        <p><a href="{{ url('/logout') }}">Sign out</a></p>
    </main>
</body>
</html>
