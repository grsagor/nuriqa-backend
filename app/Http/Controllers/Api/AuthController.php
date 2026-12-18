<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\InvalidFirebaseIdTokenException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ForgotPasswordResetRequest;
use App\Http\Requests\ForgotPasswordSendOtpRequest;
use App\Http\Requests\ForgotPasswordVerifyOtpRequest;
use App\Http\Requests\SocialLoginRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\ImageService;
use App\Services\OtpService;
use App\Services\SocialAuthService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use RuntimeException;

class AuthController extends Controller
{
    /**
     * User Signup
     */
    public function signup(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:6|confirmed',
            // Phone is optional: registration OTP is delivered by email (SMS/Twilio code is kept for other flows).
            'phone_country_code' => 'nullable|required_with:phone_number|string|regex:/^\+[1-9]\d{0,3}$/',
            'phone_number' => 'nullable|required_with:phone_country_code|string|regex:/^\d{5,20}$/',
            // The client only says what kind of account it wants; it can never choose a role id (that would allow admin signups).
            'account_type' => 'nullable|in:individual,trader',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $data = $request->only(['name', 'email']);
            $data['password'] = Hash::make($request->password);

            if ($request->filled('phone_country_code') && $request->filled('phone_number')) {
                $data['phone_country_code'] = $request->input('phone_country_code');
                $data['phone_number'] = $request->input('phone_number');
                $data['phone'] = $this->formatPhoneNumber(
                    (string) $request->input('phone_country_code'),
                    (string) $request->input('phone_number')
                );

                if (User::where('phone', $data['phone'])->exists()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Validation failed',
                        'errors' => [
                            'phone_number' => ['The phone number has already been taken.'],
                        ],
                    ], 422);
                }
            }

            $accountType = (string) $request->input('account_type', 'individual');
            $role = Role::forAccountType($accountType);
            if (! $role && $accountType === 'trader') {
                return response()->json([
                    'success' => false,
                    'message' => 'Trader accounts are not available right now.',
                ], 422);
            }
            $data['role_id'] = $role?->id;

            $user = User::create($data);

            $otpCode = OtpService::generateForUser($user, OtpService::defaultRegistrationDelivery());

            $debugOtpData = config('app.debug') ? ['otp_code' => $otpCode] : [];

            return response()->json([
                'success' => true,
                'message' => 'User registered successfully. Please verify your email with the OTP sent.',
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'phone' => $user->phone,
                        'role' => $user->role ? $user->role->name : null,
                        'role_id' => $user->role_id,
                        'trader_verification_status' => $user->traderVerificationStatus(),
                        'created_at' => $user->created_at->toISOString(),
                    ],
                    ...$debugOtpData,
                ],
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Registration failed',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Resend OTP
     */
    public function resendOtp(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'identifier' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $identifier = (string) $request->input('identifier');

            $user = User::query()
                ->where('email', $identifier)
                ->orWhere('phone', $identifier)
                ->first();
            if (! $user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not found',
                ], 404);
            }

            if ($user->email_verified_at) {
                return response()->json([
                    'success' => true,
                    'message' => 'Email already verified',
                ]);
            }

            $otpCode = OtpService::generateForUser($user, OtpService::defaultRegistrationDelivery());
            $debugOtpData = config('app.debug') ? ['otp_code' => $otpCode] : [];

            return response()->json([
                'success' => true,
                'message' => 'OTP resent successfully',
                'data' => [
                    ...$debugOtpData,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to resend OTP',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * User Login
     */
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'password' => 'required|string|min:6',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $credentials = $request->only('email', 'password');

            if (! $token = JWTAuth::attempt($credentials)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid credentials',
                ], 401);
            }

            $user = Auth::user();

            return response()->json([
                'success' => true,
                'message' => 'Login successful',
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'phone' => $user->phone,
                        'image_url' => $user->image_url,
                        'role' => $user->role ? $user->role->name : null,
                        'role_id' => $user->role_id,
                        'trader_verification_status' => $user->traderVerificationStatus(),
                        'created_at' => $user->created_at->toISOString(),
                    ],
                    'token' => $token,
                    'expires_in' => JWTAuth::factory()->getTTL() * 60, // in seconds
                    'token_type' => 'Bearer',
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Login failed',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Login or register with a Firebase ID token (Google / Apple via Firebase Auth).
     */
    public function socialLogin(SocialLoginRequest $request, SocialAuthService $socialAuthService): \Illuminate\Http\JsonResponse
    {
        try {
            $result = $socialAuthService->authenticateWithIdToken((string) $request->validated('id_token'));
            $user = $result['user'];

            return response()->json([
                'success' => true,
                'message' => 'Login successful',
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'phone' => $user->phone,
                        'image_url' => $user->image_url,
                        'role' => $user->role ? $user->role->name : null,
                        'role_id' => $user->role_id,
                        'trader_verification_status' => $user->traderVerificationStatus(),
                        'created_at' => $user->created_at->toISOString(),
                    ],
                    'token' => $result['token'],
                    'expires_in' => $result['expires_in'],
                    'token_type' => $result['token_type'],
                ],
            ]);
        } catch (InvalidFirebaseIdTokenException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired Firebase ID token.',
            ], 401);
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Social login failed',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * User Logout
     */
    public function logout(Request $request)
    {
        try {
            JWTAuth::invalidate(JWTAuth::getToken());

            return response()->json([
                'success' => true,
                'message' => 'Logout successful',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Logout failed',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Verify OTP
     */
    public function verifyOtp(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'identifier' => 'required|string',
            'otp' => 'required|string|size:6',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $identifier = (string) $request->input('identifier');
            $otp = $request->otp;

            // Get the user first
            $user = User::query()
                ->where('email', $identifier)
                ->orWhere('phone', $identifier)
                ->first();

            if (! $user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not found',
                ], 404);
            }

            if ($user->email_verified_at) {
                $token = JWTAuth::fromUser($user);

                return response()->json([
                    'success' => true,
                    'message' => 'Email already verified',
                    'data' => [
                        'user' => [
                            'id' => $user->id,
                            'name' => $user->name,
                            'email' => $user->email,
                            'phone' => $user->phone,
                            'role' => $user->role ? $user->role->name : null,
                            'role_id' => $user->role_id,
                            'trader_verification_status' => $user->traderVerificationStatus(),
                            'email_verified_at' => $user->email_verified_at ? $user->email_verified_at->toISOString() : null,
                            'created_at' => $user->created_at->toISOString(),
                        ],
                        'token' => $token,
                        'expires_in' => JWTAuth::factory()->getTTL() * 60,
                        'token_type' => 'Bearer',
                    ],
                ]);
            }

            if (! OtpService::verify($identifier, $otp)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid or expired OTP',
                ], 400);
            }

            $user->refresh();
            $token = JWTAuth::fromUser($user);

            return response()->json([
                'success' => true,
                'message' => 'OTP verified successfully',
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'phone' => $user->phone,
                        'role' => $user->role ? $user->role->name : null,
                        'role_id' => $user->role_id,
                        'trader_verification_status' => $user->traderVerificationStatus(),
                        'email_verified_at' => $user->email_verified_at ? $user->email_verified_at->toISOString() : null,
                        'created_at' => $user->created_at->toISOString(),
                    ],
                    'token' => $token,
                    'expires_in' => JWTAuth::factory()->getTTL() * 60,
                    'token_type' => 'Bearer',
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'OTP verification failed',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function myUserInfo(Request $request)
    {
        $user = JWTAuth::parseToken()->authenticate();

        $user->loadMissing('role');

        return response()->json([
            'success' => true,
            'data' => $user->makePrivateAttributesVisible()->setAttribute('trader_verification_status', $user->traderVerificationStatus()),
        ]);
    }

    public function updateNotificationSettings(Request $request)
    {
        $validated = $request->validate([
            'notification_settings' => ['required', 'array'],
        ]);

        $allowedKeys = [
            'emailNotifications',
            'requestedItemsUpdate',
            'sponsoredItemsUpdate',
            'orderedItemsUpdate',
            'newItemRequest',
            'newOrderRequest',
            'paymentReceive',
            'paymentWithdrawal',
            'reviewThanksReceive',
            'nuriqaUpdates',
            'hajiqUpdates',
        ];

        $normalized = [];
        foreach ($validated['notification_settings'] as $key => $value) {
            if (! in_array($key, $allowedKeys, true)) {
                continue;
            }
            $normalized[$key] = (bool) filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }

        $user = JWTAuth::parseToken()->authenticate();
        $current = is_array($user->notification_settings) ? $user->notification_settings : [];
        $user->notification_settings = array_merge($current, $normalized);
        $user->save();

        return response()->json([
            'success' => true,
            'data' => $user->notification_settings,
        ]);
    }

    /**
     * Update user profile
     */
    public function updateProfile(Request $request)
    {
        $user = JWTAuth::parseToken()->authenticate();

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|string|max:255',
            'email' => 'sometimes|string|email|max:255|unique:users,email,'.$user->id,
            'phone' => 'nullable|string|max:20',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'address' => 'nullable|string|max:500',
            'apartment' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'postal_code' => 'nullable|string|max:20',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $data = $request->only(['name', 'email', 'phone', 'address', 'apartment', 'city', 'postal_code']);

            // Handle image upload
            if ($request->hasFile('image')) {
                $data['image'] = ImageService::upload($request->file('image'), 'users', $user->image);
            }

            $user->update($data);

            return response()->json([
                'success' => true,
                'message' => 'Profile updated successfully',
                'data' => $user->fresh()->makePrivateAttributesVisible(),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update profile',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Change user password
     */
    public function changePassword(Request $request)
    {
        $user = JWTAuth::parseToken()->authenticate();

        $validator = Validator::make($request->all(), [
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:6|confirmed',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            // Verify current password
            if (! Hash::check($request->current_password, $user->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Current password is incorrect',
                ], 422);
            }

            // Update password
            $user->password = Hash::make($request->new_password);
            $user->save();

            return response()->json([
                'success' => true,
                'message' => 'Password changed successfully',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to change password',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Send one password-reset OTP; deliver by SMS always, and by email when OTP_SEND_EMAIL is true.
     */
    public function forgotPassword(ForgotPasswordSendOtpRequest $request): \Illuminate\Http\JsonResponse
    {
        $lookup = $this->forgotPasswordResolveLookup($request);
        if ($lookup === null || $lookup === '') {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => [
                    'identifier' => ['Could not read your email or phone.'],
                ],
            ], 422);
        }

        $user = $this->findUserByEmailOrPhone($lookup);

        if ($user) {
            OtpService::generateForUser($user, [
                'send_email' => (bool) config('otp.send_email', false),
                'send_sms' => true,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'If an account exists for this email or phone, we sent a verification code.',
        ]);
    }

    /**
     * Verify the OTP and return a short-lived reset token (not a login JWT).
     */
    public function forgotPasswordVerifyOtp(ForgotPasswordVerifyOtpRequest $request): \Illuminate\Http\JsonResponse
    {
        $lookup = $this->forgotPasswordResolveLookup($request);
        if ($lookup === null || $lookup === '') {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => [
                    'identifier' => ['Could not read your email or phone.'],
                ],
            ], 422);
        }

        $user = $this->findUserByEmailOrPhone($lookup);
        $otp = (string) $request->validated('otp');

        if (! $user || ! OtpService::matchesActiveOtp($user, $otp)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired verification code.',
            ], 400);
        }

        OtpService::clearOtpFields($user);

        $plainToken = Str::random(64);
        Cache::put($this->passwordResetCacheKey($plainToken), $user->id, now()->addMinutes(15));

        return response()->json([
            'success' => true,
            'message' => 'Verification successful. You can set a new password.',
            'data' => [
                'reset_token' => $plainToken,
            ],
        ]);
    }

    public function forgotPasswordReset(ForgotPasswordResetRequest $request): \Illuminate\Http\JsonResponse
    {
        $token = (string) $request->validated('reset_token');
        $cacheKey = $this->passwordResetCacheKey($token);
        $userId = Cache::pull($cacheKey);

        if (! $userId) {
            return response()->json([
                'success' => false,
                'message' => 'This reset link has expired. Please start again.',
            ], 400);
        }

        $user = User::query()->find($userId);
        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'User not found.',
            ], 404);
        }

        $user->password = $request->validated('password');
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Password updated successfully. You can log in with your new password.',
        ]);
    }

    private function passwordResetCacheKey(string $token): string
    {
        return 'password_reset_token:'.hash('sha256', $token);
    }

    private function forgotPasswordResolveLookup(Request $request): ?string
    {
        $hasPair = $request->filled('phone_country_code') && $request->filled('phone_number');

        if ($hasPair) {
            return $this->formatPhoneNumber(
                (string) $request->input('phone_country_code'),
                (string) $request->input('phone_number')
            );
        }

        $rawId = $request->input('identifier');
        if (! is_string($rawId)) {
            return null;
        }

        $id = trim($rawId);
        if ($id === '') {
            return null;
        }

        if (filter_var($id, FILTER_VALIDATE_EMAIL)) {
            return $id;
        }

        return preg_replace('/\s+/', '', $id) ?: null;
    }

    private function findUserByEmailOrPhone(string $lookup): ?User
    {
        return User::query()
            ->where(function ($query) use ($lookup) {
                $query->where('email', $lookup)
                    ->orWhere('phone', $lookup);
            })
            ->first();
    }

    private function formatPhoneNumber(string $countryCode, string $phoneNumber): string
    {
        $normalizedCountryCode = trim($countryCode);
        $digitsOnlyPhone = preg_replace('/\D+/', '', $phoneNumber) ?? '';

        return $normalizedCountryCode.$digitsOnlyPhone;
    }
}
