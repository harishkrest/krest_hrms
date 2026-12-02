@extends('layouts.app')
@section('title', 'Users & Roles')

@section('content')
<div class="card">
    <div class="card-header py-3 d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <h1 class="page-title fs-5">Users &amp; Roles</h1>
        <div class="d-flex gap-2">
            <form class="d-flex gap-2"><select name="role" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All roles</option>
                @foreach (config('hrms.roles') as $k => $l)<option value="{{ $k }}" @selected(request('role') === $k)>{{ $l }}</option>@endforeach</select>
                <input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Search"></form>
            <button class="btn btn-sm btn-primary text-nowrap" data-bs-toggle="collapse" data-bs-target="#newUser"><i class="bi bi-plus-lg"></i> Add User</button>
        </div>
    </div>
    <form method="POST" action="{{ route('users.store') }}" class="collapse border-bottom" id="newUser">@csrf
        <div class="card-body row g-2 align-items-end">
            <x-field name="name" label="Name" required col="3"/>
            <x-field name="email" label="Email" type="email" required col="3"/>
            <x-field name="mobile" label="Mobile" col="2"/>
            <x-field name="role" label="Role" required col="2" :options="config('hrms.roles')"/>
            <x-field name="password" label="Password" type="password" required col="2"/>
            <div class="col-12 text-end"><button class="btn btn-sm btn-primary">Create</button></div>
        </div>
    </form>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Name</th><th>Email / Mobile</th><th>Employee</th><th>Role</th><th>Last login</th><th>Active</th><th></th></tr></thead>
        <tbody>@foreach ($users as $u)
            <tr>
                <td colspan="6" class="p-0">
                    <form method="POST" action="{{ route('users.update', $u) }}" class="d-flex align-items-center gap-2 px-2 py-1" id="uf{{ $u->id }}">@csrf @method('PUT')
                        <input name="name" value="{{ $u->name }}" class="form-control form-control-sm" style="max-width:170px">
                        <input name="email" value="{{ $u->email }}" class="form-control form-control-sm" style="max-width:200px">
                        <input name="mobile" value="{{ $u->mobile }}" class="form-control form-control-sm" style="max-width:120px">
                        <span class="small text-muted text-nowrap" style="width:120px">{{ $u->employee?->employee_code ?? '-' }}</span>
                        <select name="role" class="form-select form-select-sm" style="max-width:160px">@foreach (config('hrms.roles') as $k => $l)<option value="{{ $k }}" @selected($u->role === $k)>{{ $l }}</option>@endforeach</select>
                        <span class="small text-muted text-nowrap" style="width:120px">{{ $u->last_login_at?->diffForHumans() ?? 'never' }}</span>
                        <input type="password" name="password" placeholder="new password" class="form-control form-control-sm" style="max-width:130px">
                        <div class="form-check form-switch"><input type="hidden" name="is_active" value="0"><input class="form-check-input" type="checkbox" name="is_active" value="1" @checked($u->is_active)></div>
                        <button class="btn btn-sm btn-outline-primary">Save</button>
                    </form>
                </td>
                <td><form method="POST" action="{{ route('users.revoke', $u) }}" data-confirm="Sign {{ $u->name }} out of all mobile devices?">@csrf
                    <button class="btn btn-sm btn-link text-danger" title="Sign out of mobile"><i class="bi bi-phone-flip"></i></button></form></td>
            </tr>
        @endforeach</tbody>
    </table></div>
    <div class="card-footer bg-white">{{ $users->links() }}</div>
</div>
<div class="card mt-3"><div class="card-header">Role permissions (config/hrms.php)</div>
    <table class="table table-sm mb-0"><tbody>
        <tr><th>Super Admin</th><td>All modules</td></tr>
        @foreach (config('hrms.permissions') as $role => $mods)<tr><th>{{ config('hrms.roles.'.$role) }}</th><td>{{ $mods ? implode(', ', $mods) : 'Mobile app only' }}</td></tr>@endforeach
    </tbody></table></div>
@endsection
