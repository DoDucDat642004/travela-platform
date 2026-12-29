<?php

namespace App\Http\Controllers\clients;

use App\Http\Controllers\Controller;
use App\Models\clients\Login;
use Exception;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class LoginGoogleController extends Controller
{
    protected $user;

    public function __construct()
    {
        $this->user = new Login();
    }

    public function redirectToGoogle()
    {
        return Socialite::driver('google')->redirect();
    }

    public function handleGoogleCallback()
    {
        try {
            $user = Socialite::driver('google')->stateless()->user();
            if (empty($user->email)) {
                return redirect()->route('login')->with('error', 'Tài khoản Google không cung cấp email hợp lệ.');
            }

            $finduser = $this->user->checkUserExistGoogle($user->id);
            if ($finduser) {
                if (($finduser->isActive ?? 'y') !== 'y' || in_array($finduser->status ?? null, ['b', 'd'], true)) {
                    return redirect()->route('login')->with('error', 'Tài khoản của bạn đã bị khóa hoặc vô hiệu hóa.');
                }
                session()->regenerate();
                session()->put('username', $finduser->username);
                session()->put('userId', $finduser->userId);
                return redirect()->intended('/');
            }

            $data_google = [
                'google_id' => $user->id,
                'fullName' => $user->name ?? '',
                'username' => 'user-google-' . Str::lower(Str::random(12)),
                'password' => Hash::make(Str::random(48)),
                'email' => $user->email,
                'isActive' => 'y',
            ];
            $newUser = $this->user->registerAcount($data_google);
            if ($newUser && isset($newUser->username)) {
                session()->regenerate();
                session()->put('username', $newUser->username);
                session()->put('userId', $newUser->userId);
                return redirect()->intended('/');
            }

            return redirect()->route('login')->with('error', 'Có lỗi xảy ra trong quá trình đăng ký người dùng mới');
        } catch (Exception $e) {
            Log::error('Google OAuth callback failed', ['error' => $e->getMessage()]);
            return redirect()->route('login')->with('error', 'Đăng nhập Google thất bại, vui lòng thử lại.');
        }
    }
}
