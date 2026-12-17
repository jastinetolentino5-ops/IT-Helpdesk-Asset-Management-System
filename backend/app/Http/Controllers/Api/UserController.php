<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    // GET /api/users?role=technician&search=alex
    public function index(Request $request): JsonResponse
    {
        $query = User::select('id', 'name', 'email', 'role', 'department', 'created_at')
            ->withCount(['assignedAssets', 'requestedTickets'])
            ->orderBy('name');

        if ($request->filled('role')) {
            $query->where('role', $request->string('role'));
        }

        if ($request->filled('search')) {
            $search = $request->string('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('department', 'like', "%{$search}%");
            });
        }

        return response()->json([
            'data' => $query->get(),
        ]);
    }

    // POST /api/users (Admin only)
    public function store(Request $request): JsonResponse
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Forbidden. Only admins can create users.'], 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in(['admin', 'technician', 'employee'])],
            'department' => ['nullable', 'string', 'max:255'],
        ]);

        $user = User::create($validated);
        $user->loadCount(['assignedAssets', 'requestedTickets']);

        return response()->json([
            'message' => 'User created successfully.',
            'data' => $user,
        ], 201);
    }

    // PUT /api/users/{user} (Admin only)
    public function update(Request $request, User $user): JsonResponse
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Forbidden. Only admins can update users.'], 403);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:8'],
            'role' => ['sometimes', 'required', Rule::in(['admin', 'technician', 'employee'])],
            'department' => ['nullable', 'string', 'max:255'],
        ]);

        // Prevent admin from accidentally demoting themselves
        if ($user->id === $request->user()->id && isset($validated['role']) && $validated['role'] !== 'admin') {
            return response()->json([
                'message' => 'You cannot remove your own admin role.',
            ], 422);
        }

        // Only update password if a new password was actually provided
        if (empty($validated['password'])) {
            unset($validated['password']);
        }

        $user->update($validated);
        $user->loadCount(['assignedAssets', 'requestedTickets']);

        return response()->json([
            'message' => 'User updated successfully.',
            'data' => $user,
        ]);
    }

    // DELETE /api/users/{user} (Admin only)
    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Forbidden. Only admins can delete users.'], 403);
        }

        // Prevent admin from deleting their own account
        if ($user->id === $request->user()->id) {
            return response()->json([
                'message' => 'You cannot delete your own account.',
            ], 422);
        }

        $user->delete();

        return response()->json([
            'message' => 'User deleted successfully.',
        ]);
    }
}