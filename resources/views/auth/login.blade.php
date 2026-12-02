<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · {{ config('app.name', 'Krest HRMS') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: Inter, sans-serif; min-height:100vh; background: linear-gradient(135deg,#0b2a5b 0%,#1f6feb 100%); }
        .login-card { max-width: 420px; border:0; border-radius:18px; }
        .brand { font-weight:700; font-size:1.6rem; color:#0b2a5b; }
        .tagline { font-style: italic; color:#fff; opacity:.85; }
    </style>
</head>
<body class="d-flex align-items-center justify-content-center p-3">
<div class="w-100" style="max-width:420px">
    <div class="card login-card shadow-lg">
        <div class="card-body p-4 p-md-5">
            <div class="brand mb-1"><i class="bi bi-shield-shaded text-primary"></i> HRMS</div>
            <p class="text-muted mb-4">Sign in to the admin panel</p>
            @include('partials.flash')
            <form method="POST" action="{{ url('/login') }}">
                @csrf
                <div class="mb-3">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" value="{{ old('email') }}" class="form-control form-control-lg" required autofocus>
                </div>
                <div class="mb-3">
                    <label class="form-label">Password</label>
                    <input type="password" name="password" class="form-control form-control-lg" required>
                </div>
                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" name="remember" id="remember">
                    <label class="form-check-label" for="remember">Keep me signed in</label>
                </div>
                <button class="btn btn-primary btn-lg w-100">Sign in</button>
            </form>
        </div>
    </div>
    <p class="text-center tagline mt-4 fs-5">Smart HR. A Productive Workplace.</p>
</div>
</body>
</html>
