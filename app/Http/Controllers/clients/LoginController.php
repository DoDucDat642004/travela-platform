<?php

namespace App\Http\Controllers\clients;

use App\Http\Controllers\Controller;
use App\Models\clients\Login;
use App\Models\clients\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class LoginController extends Controller
{
    private $login;
    protected $user;

    public function __construct()
    {
        $this->login = new Login();
        $this->user = new User();
    }

    public function index()
    {
        $title = 'Đăng nhập';
        return view('clients.login', compact('title'));
    }

    public function register(Request $request)
    {
        $username_regis = trim((string) $request->username_regis);
        $email = trim((string) $request->email);
        $password_regis = (string) $request->password_regis;
        $re_password_regis = (string) $request->re_password;

        if ($username_regis === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password_regis) < 6) {
            return response()->json([
                'success' => false,
                'message' => 'Thông tin đăng ký không hợp lệ (mật khẩu tối thiểu 6 ký tự)!',
            ], 422);
        }

        if ($re_password_regis !== '' && $password_regis !== $re_password_regis) {
            return response()->json([
                'success' => false,
                'message' => 'Mật khẩu xác nhận không khớp!',
            ], 422);
        }

        if ($this->login->checkUserExist($username_regis, $email)) {
            return response()->json([
                'success' => false,
                'message' => 'Tên người dùng hoặc email đã tồn tại!',
            ]);
        }

        $activation_token = Str::random(60);
        $this->login->registerAcount([
            'username' => $username_regis,
            'email' => $email,
            'password' => Hash::make($password_regis),
            'activation_token' => $activation_token,
            'isActive' => 'n',
        ]);

        $this->sendActivationEmail($email, $activation_token);

        return response()->json([
            'success' => true,
            'message' => 'Đăng ký thành công! Vui lòng kiểm tra email để kích hoạt tài khoản.',
        ]);
    }

    public function sendActivationEmail($email, $token)
    {
        $activation_link = route('activate.account', ['token' => $token]);

        Mail::send('clients.mail.emails_activation', ['link' => $activation_link], function ($message) use ($email) {
            $message->to($email);
            $message->subject('Kích hoạt tài khoản của bạn');
        });
    }

    public function activateAccount($token)
    {
        $user = $this->login->getUserByToken($token);
        if ($user) {
            $this->login->activateUserAccount($token);
            return redirect('/login')->with('message', 'Tài khoản của bạn đã được kích hoạt!');
        }
        return redirect('/login')->with('error', 'Mã kích hoạt không hợp lệ!');
    }

    public function login(Request $request)
    {
        $username = trim((string) $request->username);
        $password = (string) $request->password;

        $user_login = $this->login->login([
            'username' => $username,
            'plain_password' => $password,
        ]);

        if ($user_login !== null) {
            $request->session()->regenerate();
            $request->session()->put('username', $user_login->username);
            $request->session()->put('userId', $user_login->userId);
            $request->session()->put('avatar', $user_login->avatar ?? '');
            toastr()->success('Đăng nhập thành công!', [], 'Thông báo');
            return response()->json([
                'success' => true,
                'message' => 'Đăng nhập thành công!',
                'redirectUrl' => route('home'),
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Thông tin tài khoản không chính xác hoặc chưa được kích hoạt!',
        ]);
    }

    public function logout(Request $request)
    {
        $request->session()->forget(['username', 'avatar', 'userId', 'verified_momo_payments']);
        $request->session()->regenerateToken();
        toastr()->success('Đăng xuất thành công!', [], 'Thông báo');
        return redirect()->route('home');
    }
}
