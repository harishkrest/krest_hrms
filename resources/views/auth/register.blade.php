<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Register your company · Krest HRMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/cres.css') }}?v=2" rel="stylesheet">
</head>
<body class="py-4">
<div class="container" style="max-width:980px">
    <form method="POST" action="{{ url('/register') }}" class="entry-screen">
        @csrf
        <div class="entry-head"><h1><i class="bi bi-buildings"></i> Register your company</h1><a href="{{ route('login') }}" class="text-white small">Already registered? Sign in</a></div>
        <div class="entry-body">
            @include('partials.flash')
            <fieldset class="cres-group"><legend>Choose a plan (priced by number of employees)</legend>
                <div class="row g-2">
                    @foreach ($plans as $p)
                        <div class="col-md-3">
                            <label class="card h-100 p-2" style="cursor:pointer">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="plan_id" value="{{ $p->id }}" @checked(old('plan_id', $selected ? ($selected === $p->code ? $p->id : null) : ($loop->index === 1 ? $p->id : null)) == $p->id) required>
                                    <span class="fw-bold">{{ $p->name }}</span>
                                </div>
                                <div class="fs-5 fw-bold text-primary">₹{{ number_format($p->price_monthly) }}<span class="fs-6 text-muted">/mo</span></div>
                                <div class="small">Up to <b>{{ number_format($p->max_employees) }}</b> employees</div>
                                <div class="small text-muted">{{ $p->description }}</div>
                                <div class="small text-success mt-1">{{ $p->trial_days }}-day free trial</div>
                            </label>
                        </div>
                    @endforeach
                </div>
            </fieldset>
            <div class="row g-2">
                <div class="col-md-7"><fieldset class="cres-group h-100"><legend>Company</legend><div class="row g-2">
                    <x-field name="company_name" label="Company Name" col="12" required/>
                    <x-field name="industry" label="Industry" col="6" :options="array_combine($i = ['Retail', 'Jewellery', 'Manufacturing', 'IT Services', 'Hospitality', 'Healthcare', 'Education', 'Logistics', 'Other'], $i)"/>
                    <x-field name="state" label="State" col="6" required :options="array_combine($s = ['Andhra Pradesh', 'Delhi', 'Gujarat', 'Karnataka', 'Kerala', 'Madhya Pradesh', 'Maharashtra', 'Punjab', 'Rajasthan', 'Tamil Nadu', 'Telangana', 'Uttar Pradesh', 'West Bengal', 'Other'], $s)"/>
                    <x-field name="city" label="City" col="12"/>
                </div></fieldset></div>
                <div class="col-md-5"><fieldset class="cres-group h-100"><legend>Administrator</legend><div class="row g-2">
                    <x-field name="admin_name" label="Your Name" col="12" required/>
                    <x-field name="email" label="Work Email" type="email" col="12" required/>
                    <x-field name="mobile" label="Mobile" col="12" required/>
                    <x-field name="password" label="Password" type="password" col="6" required/>
                    <x-field name="password_confirmation" label="Confirm" type="password" col="6" required/>
                </div></fieldset></div>
            </div>
            <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="terms" value="1" id="terms" required>
                <label class="form-check-label small" for="terms">I agree to the terms of service and privacy policy.</label></div>
        </div>
        <div class="entry-foot"><button class="btn btn-brass px-4"><i class="bi bi-check2-circle"></i> Create company &amp; start trial</button></div>
    </form>
    <p class="text-center text-muted small mt-3">You get a unique <b>Company ID</b> - all your users sign in with it, and your data is kept separate from every other company.</p>
</div>
</body>
</html>
