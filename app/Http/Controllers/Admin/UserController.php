<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        return view('settings.users', [
            'users' => User::with('employee')
                ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%$t%")->orWhere('email', 'like', "%$t%")))
                ->when($request->role, fn ($q, $r) => $q->where('role', $r))
                ->orderBy('name')->paginate(25)->withQueryString(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', Rule::unique('users')->where('company_id', $this->companyId())],
            'mobile' => ['nullable', 'string', 'max:20', Rule::unique('users')->where('company_id', $this->companyId())],
            'role' => ['required', Rule::in(array_keys(config('hrms.roles')))],
            'password' => 'required|string|min:8',
        ]);
        User::create($data + ['is_active' => true]);
        return back()->with('success', 'User created.');
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', Rule::unique('users')->where('company_id', $this->companyId())->ignore($user->id)],
            'mobile' => ['nullable', 'string', 'max:20', Rule::unique('users')->where('company_id', $this->companyId())->ignore($user->id)],
            'role' => ['required', Rule::in(array_keys(config('hrms.roles')))],
            'password' => 'nullable|string|min:8',
        ]);
        if (blank($data['password'] ?? null)) unset($data['password']);
        $data['is_active'] = $request->boolean('is_active');

        if ($user->id === auth()->id() && (! $data['is_active'] || $data['role'] !== $user->role)) {
            return back()->with('error', 'You cannot deactivate yourself or change your own role.');
        }
        $user->update($data);
        if (! $user->is_active) {
            $user->tokens()->delete(); // force mobile logout
        }
        return back()->with('success', 'User updated.');
    }

    /** Admin "device logout" (PRD §11.6) - revokes every mobile token. */
    public function revokeTokens(User $user)
    {
        $user->tokens()->delete();
        return back()->with('success', "All mobile sessions for {$user->name} were signed out.");
    }

    public function audit(Request $request)
    {
        return view('settings.audit', [
            'logs' => AuditLog::with('user')
                ->when($request->action, fn ($q, $a) => $q->where('action', $a))
                ->latest('id')->paginate(40)->withQueryString(),
        ]);
    }
}
