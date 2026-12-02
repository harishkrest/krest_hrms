<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · Krest HRMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/cres.css') }}?v=2" rel="stylesheet">
</head>
<body>
<div class="cres-auth">
    <div class="brand-side">
        <h1><i class="bi bi-gem"></i> KREST <span>HRMS</span></h1>
        <p class="fs-5 fst-italic text-white-50">Smart HR. A Productive Workplace.</p>
        <ul class="list-unstyled mt-3">
            <li><i class="bi bi-qr-code-scan text-warning"></i> Dynamic QR + geofence attendance</li>
            <li><i class="bi bi-fingerprint text-warning"></i> Plug-and-play attendance machines</li>
            <li><i class="bi bi-cash-stack text-warning"></i> Payroll with PF, ESIC, PT, LWF & TDS</li>
            <li><i class="bi bi-buildings text-warning"></i> Every company's data kept separate</li>
        </ul>
    </div>
    <div class="form-side">
        <div class="login-box">
            <div class="entry-head"><span class="title"><i class="bi bi-box-arrow-in-right"></i> Sign in</span><span class="meta">Admin panel</span></div>
            <div class="entry-body p-4">
                @include('partials.flash')
                <form method="POST" action="{{ url('/login') }}">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label">Company ID</label>
                        <input name="company_id" value="{{ old('company_id', $companyId) }}" class="form-control form-control-lg text-uppercase" placeholder="e.g. KR100001" autocomplete="organization">
                        <div class="form-text">Shown when your company registered. Leave blank only for the platform owner.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" value="{{ old('email') }}" class="form-control form-control-lg" required autofocus>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <input type="password" name="password" class="form-control form-control-lg" required>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="remember" id="remember">
                        <label class="form-check-label small" for="remember">Keep me signed in</label>
                    </div>
                    <button class="btn btn-primary btn-lg w-100">Sign in</button>
                </form>
            </div>
            <div class="entry-foot justify-content-center small">New company? <a href="{{ route('register') }}" class="ms-1 fw-semibold">Register and start a free trial</a></div>
        </div>
    </div>
</div>
</body>
</html>
