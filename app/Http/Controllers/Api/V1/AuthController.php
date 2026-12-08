<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * Registrasi pengguna baru (Pembeli / Customer).
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = new User([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);
        $user->role = UserRole::Customer;
        $user->save();

        $expiresMinutes = max(1, (int) config('sanctum.expiration', 480));
        $deviceName = (string) ($validated['device_name'] ?? 'api-client');
        $newToken = $user->createToken(
            $deviceName,
            $user->tokenAbilities(),
            now()->addMinutes($expiresMinutes),
        );

        return response()->json([
            'message' => 'Registrasi berhasil.',
            'data' => [
                'user' => new UserResource($user),
                'token_type' => 'Bearer',
                'access_token' => $newToken->plainTextToken,
                'expires_at' => $newToken->accessToken->expires_at?->toIso8601String(),
                'expires_in' => $expiresMinutes * 60,
            ],
        ], 201);
    }

    /**
     * Login untuk semua peran (Superadmin, Admin UMKM, Customer).
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = User::with(['stores.category'])->where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            // Pesan error seragam untuk email maupun password salah (anti-user enumeration).
            return response()->json([
                'message' => 'Email atau password yang Anda masukkan salah.',
                'code' => 'INVALID_CREDENTIALS',
            ], 401);
        }

        $expiresMinutes = max(1, (int) config('sanctum.expiration', 480));
        $deviceName = (string) ($validated['device_name'] ?? 'api-client');
        $newToken = $user->createToken(
            $deviceName,
            $user->tokenAbilities(),
            now()->addMinutes($expiresMinutes),
        );

        return response()->json([
            'data' => [
                'user' => new UserResource($user),
                'token_type' => 'Bearer',
                'access_token' => $newToken->plainTextToken,
                'expires_at' => $newToken->accessToken->expires_at?->toIso8601String(),
                'expires_in' => $expiresMinutes * 60,
            ],
        ], 200);
    }

    /**
     * Logout dan cabut hanya token yang sedang dipakai.
     */
    public function logout(Request $request): JsonResponse
    {
        if ($request->user()) {
            $request->user()->currentAccessToken()?->delete();
        }

        return response()->json([
            'message' => 'Logged out successfully',
        ], 200);
    }

    /**
     * Profil pengguna yang sedang terautentikasi.
     */
    public function me(Request $request): UserResource
    {
        $user = $request->user()->load(['stores.category']);

        return new UserResource($user);
    }
}
