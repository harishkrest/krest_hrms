<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class AuthController extends ApiController
{
    /** Login with email, mobile number or employee code. */
    public function login(Request $request)
    {
        $data = $request->validate([
            'login' => 'required|string',
            'password' => 'required|string',
            'device_id' => 'required|string|max:120',
            'device_name' => 'nullable|string|max:120',
            'platform' => 'required|in:android,ios',
            'app_version' => 'nullable|string|max:20',
            'push_token' => 'nullable|string|max:255',
        ]);

        $key = 'api-login:'.strtolower($data['login']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['login' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.']);
        }

        $user = User::where('email', $data['login'])->orWhere('mobile', $data['login'])
            ->orWhereHas('employee', fn ($q) => $q->where('employee_code', $data['login']))
            ->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 300);
            throw ValidationException::withMessages(['login' => 'Invalid credentials.']);
        }
        if (! $user->is_active) {
            throw ValidationException::withMessages(['login' => 'Your account is inactive. Contact HR.']);
        }

        $device = UserDevice::updateOrCreate(
            ['user_id' => $user->id, 'device_id' => $data['device_id']],
            ['platform' => $data['platform'], 'model' => $data['device_name'] ?? null,
             'app_version' => $data['app_version'] ?? null, 'push_token' => $data['push_token'] ?? null, 'last_seen_at' => now()]
        );
        if ($device->is_blocked) {
            throw ValidationException::withMessages(['login' => 'This device has been blocked by the administrator.']);
        }

        RateLimiter::clear($key);
        $user->update(['last_login_at' => now(), 'last_login_ip' => $request->ip()]);
        $token = $user->createToken($data['device_name'] ?? $data['platform'], ['*'], now()->addDays(30))->plainTextToken;

        return $this->ok(['token' => $token, 'user' => $this->userPayload($user)], 'Welcome back');
    }

    public function me(Request $request)
    {
        return $this->ok($this->userPayload($request->user()));
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();
        return $this->ok(null, 'Logged out');
    }

    public function updatePushToken(Request $request)
    {
        $data = $request->validate(['device_id' => 'required|string', 'push_token' => 'required|string']);
        UserDevice::where(['user_id' => $request->user()->id, 'device_id' => $data['device_id']])
            ->update(['push_token' => $data['push_token'], 'last_seen_at' => now()]);
        return $this->ok(null, 'Saved');
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate(['current_password' => 'required|current_password:sanctum', 'password' => 'required|string|min:8|confirmed']);
        $request->user()->update(['password' => $data['password']]);
        return $this->ok(null, 'Password changed');
    }

    private function userPayload(User $user): array
    {
        $user->loadMissing('employee.designation', 'employee.department', 'employee.grade', 'employee.branch', 'employee.manager', 'employee.shift');
        $isManager = $user->isPeopleManager() || $user->hasRole('manager', 'hr_manager', 'super_admin');
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'role_label' => $user->roleLabel(),
            'is_manager' => $isManager,
            'is_security' => $user->hasRole('security', 'super_admin'),
            'has_employee' => (bool) $user->employee,
            'employee' => $user->employee?->toApiArray(),
        ];
    }
}
