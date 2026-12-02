<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Every API response uses the same envelope so the Android and iOS apps
 * can decode it with one generic type:
 *   { "success": true, "message": "...", "data": ... }
 * Validation errors (422) are Laravel's default: { "message": "...", "errors": {...} }
 */
abstract class ApiController extends Controller
{
    protected function ok(mixed $data = null, string $message = 'OK', int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], $status);
    }

    protected function fail(string $message, int $status = 422): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message, 'data' => null], $status);
    }

    protected function employee(Request $request): Employee
    {
        $e = $request->user()->employee;
        abort_if(! $e, 403, 'No employee profile is linked to this login.');
        return $e;
    }
}
