<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\admin\LoginModel;
use Illuminate\Http\Request;

class LoginAdminController extends Controller
{
    private $login;

    public function __construct()
    {
        $this->login = new LoginModel();
    }

    public function index()
    {
        $title = 'Đăng nhập';
        return view('admin.login', compact('title'));
    }

    public function loginAdmin(Request $request)
    {
        $username = trim((string) $request->username);
        $plainPassword = (string) $request->password;

        $login = $this->login->login($username, $plainPassword);

        if ($login !== null) {
            $request->session()->regenerate();
            $request->session()->put('admin', $login->username);
            toastr()->success('Đăng nhập thành công');
            return redirect()->route('admin.dashboard');
        }

        toastr()->error('Thông tin đăng nhập không chính xác');
        return redirect()->route('admin.login');
    }

    public function logout(Request $request)
    {
        $request->session()->forget('admin');
        $request->session()->regenerateToken();
        toastr()->success('Đăng xuất thành công!', [], 'Thông báo');
        return redirect()->route('admin.login');
    }
}
