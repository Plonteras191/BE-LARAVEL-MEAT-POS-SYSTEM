<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;

class AuthController extends Controller
{
    // Hardcoded admin credentials
    private const ADMIN_USERS = [
        [
            'username' => 'MegaFarm@admin',
            'password' => 'adminmegafarm',
            'name' => 'Admin 1'
        ],
        [
            'username' => 'MegaFarm@admin2',
            'password' => 'adminmegafarm2',
            'name' => 'Admin 2'
        ]
    ];

    /**
     * Find admin user by username
     */
    private function findAdmin($username)
    {
        foreach (self::ADMIN_USERS as $admin) {
            if ($admin['username'] === $username) {
                return $admin;
            }
        }
        return null;
    }

    /**
     * Login with hardcoded credentials
     */
    public function login(Request $request)
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        // Rate limiting - check attempts
        $key = 'login-attempts:' . $request->ip();
        $attempts = Cache::get($key, 0);

        if ($attempts >= 5) {
            $remainingTime = Cache::get($key . ':timeout', 0);
            if ($remainingTime > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Too many login attempts. Please try again in {$remainingTime} seconds."
                ], 429);
            }
            // Reset attempts after timeout
            Cache::forget($key);
            $attempts = 0;
        }

        // Find admin user
        $admin = $this->findAdmin($request->username);

        // Check credentials
        if (!$admin || $request->password !== $admin['password']) {
            // Increment failed attempts
            Cache::put($key, $attempts + 1, now()->addMinutes(15));

            if ($attempts + 1 >= 5) {
                Cache::put($key . ':timeout', 60, now()->addMinutes(1));
            }

            return response()->json([
                'success' => false,
                'message' => 'Invalid username or password'
            ], 401);
        }

        // Clear failed attempts on successful login
        Cache::forget($key);
        Cache::forget($key . ':timeout');

        // Generate secure token
        $token = Str::random(64);
        $expiry = now()->addHours(24);

        // Store token in cache
        Cache::put('auth_token:' . $token, [
            'username' => $admin['username'],
            'name' => $admin['name'],
            'created_at' => now()->toIso8601String()
        ], $expiry);

        return response()->json([
            'success' => true,
            'message' => 'Login successful',
            'data' => [
                'user' => [
                    'username' => $admin['username'],
                    'name' => $admin['name'],
                ],
                'token' => $token,
                'expiry' => $expiry->toIso8601String()
            ]
        ]);
    }

    /**
     * Logout (invalidate token)
     */
    public function logout(Request $request)
    {
        $token = $request->bearerToken();

        if ($token) {
            Cache::forget('auth_token:' . $token);
        }

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully'
        ]);
    }

    /**
     * Get authenticated user
     */
    public function me(Request $request)
    {
        $token = $request->bearerToken();

        if (!$token) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 401);
        }

        $user = Cache::get('auth_token:' . $token);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Token expired or invalid'
            ], 401);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'user' => [
                    'username' => $user['username'],
                    'name' => $user['name'],
                ]
            ]
        ]);
    }

    /**
     * Validate token (middleware helper)
     */
    public static function validateToken($token)
    {
        if (!$token) {
            return null;
        }

        return Cache::get('auth_token:' . $token);
    }
}
