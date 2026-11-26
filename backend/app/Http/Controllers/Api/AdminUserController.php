<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class AdminUserController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(
            User::query()
                ->select(['id', 'name', 'email', 'telephone', 'role', 'created_at'])
                ->latest()
                ->paginate(25)
        );
    }

    public function promote(User $user): JsonResponse
    {
        if ($user->role !== User::ROLE_CLIENT) {
            return response()->json([
                'message' => 'Seuls les comptes clients peuvent être promus.',
            ], Response::HTTP_CONFLICT);
        }

        $user->role = User::ROLE_ADMIN;
        $user->save();

        return response()->json([
            'message' => 'Le client a été promu administrateur.',
            'user' => $user->only('id', 'name', 'email', 'telephone', 'role'),
        ]);
    }

    public function demote(Request $request, User $user): JsonResponse
    {
        if ($user->role !== User::ROLE_ADMIN) {
            return response()->json([
                'message' => 'Seuls les administrateurs peuvent être rétrogradés.',
            ], Response::HTTP_CONFLICT);
        }

        if ($request->user()->is($user)) {
            return response()->json([
                'message' => 'Vous ne pouvez pas rétrograder votre propre compte.',
            ], Response::HTTP_CONFLICT);
        }

        $user->role = User::ROLE_CLIENT;
        $user->save();

        return response()->json([
            'message' => 'L’administrateur a été rétrogradé au rôle client.',
            'user' => $user->only('id', 'name', 'email', 'telephone', 'role'),
        ]);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'telephone' => ['nullable', 'string', 'max:32'],
            'role' => ['sometimes', Rule::in(User::ROLES)],
        ]);

        if (
            isset($validated['role'])
            && $request->user()->is($user)
            && $validated['role'] !== $user->role
        ) {
            return response()->json([
                'message' => 'Vous ne pouvez pas modifier votre propre rôle.',
            ], Response::HTTP_CONFLICT);
        }

        $role = $validated['role'] ?? $user->role;
        unset($validated['role']);
        $user->fill($validated);
        $user->role = $role;
        $user->save();

        return response()->json([
            'message' => 'Le compte a été modifié.',
            'user' => $user->only('id', 'name', 'email', 'telephone', 'role'),
        ]);
    }

    public function supprimer(User $user)
    {
        if ($user->role === User::ROLE_ADMIN) {
            return response()->json([
                'message' => 'Les comptes administrateur ne peuvent pas être supprimés.',
            ], Response::HTTP_CONFLICT);
        }
        $user->delete();

        return response()->json([
            'message' => 'Le compte a été supprimé.',
        ]);
    }
}
