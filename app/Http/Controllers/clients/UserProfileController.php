<?php

namespace App\Http\Controllers\clients;

use App\Http\Controllers\Controller;
use App\Support\PasswordHashVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserProfileController extends Controller
{
    public function __construct()
    {
        parent::__construct();
    }

    public function index()
    {
        $title = 'Thông tin cá nhân';
        $userId = $this->getUserId();
        $user = $this->user->getUser($userId);
        return view('clients.user-profile', compact('title', 'user'));
    }

    public function update(Request $req)
    {
        $validated = $req->validate([
            'fullName' => 'required|string|max:255',
            'address' => 'nullable|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:20',
        ]);

        $dataUpdate = [
            'fullName' => $validated['fullName'],
            'address' => $validated['address'] ?? '',
            'email' => $validated['email'],
            'phoneNumber' => $validated['phone'] ?? '',
        ];

        $userId = $this->getUserId();
        $update = $this->user->updateUser($userId, $dataUpdate);
        if (!$update) {
            return response()->json(['error' => true, 'message' => 'Bạn chưa thay đổi thông tin nào, vui lòng kiểm tra lại!']);
        }
        return response()->json(['success' => true, 'message' => 'Cập nhật thông tin thành công!']);
    }

    public function changePassword(Request $req)
    {
        $userId = $this->getUserId();
        $user = $this->user->getUser($userId);
        if (!$user) {
            return response()->json(['error' => true, 'message' => 'Không tìm thấy người dùng.'], 404);
        }

        $oldPass = (string) $req->input('oldPass', '');
        $newPass = (string) $req->input('newPass', '');
        if (strlen($newPass) < 6) {
            return response()->json(['error' => true, 'message' => 'Mật khẩu mới phải có ít nhất 6 ký tự.'], 422);
        }

        $verification = PasswordHashVerifier::verify($oldPass, $user->password ?? null);
        if (!$verification['valid']) {
            return response()->json(['error' => true, 'message' => 'Mật khẩu cũ không chính xác.'], 400);
        }

        if (hash_equals($oldPass, $newPass)) {
            return response()->json(['error' => true, 'message' => 'Mật khẩu mới trùng với mật khẩu cũ!'], 422);
        }

        $this->user->updateUser($userId, ['password' => Hash::make($newPass)]);
        return response()->json(['success' => true, 'message' => 'Đổi mật khẩu thành công!']);
    }

    public function changeAvatar(Request $req)
    {
        $userId = $this->getUserId();
        $req->validate([
            'avatar' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:5120',
        ]);

        $avatar = $req->file('avatar');
        $extMap = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];
        $ext = $extMap[$avatar->getMimeType()] ?? 'jpg';
        $filename = Str::uuid()->toString() . '.' . $ext;

        $targetDir = public_path('clients/assets/images/user-profile');
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        $user = $this->user->getUser($userId);
        if ($user && !empty($user->avatar)) {
            $oldAvatarPath = $targetDir . DIRECTORY_SEPARATOR . basename($user->avatar);
            if (is_file($oldAvatarPath)) {
                unlink($oldAvatarPath);
            }
        }

        $avatar->move($targetDir, $filename);
        $update = $this->user->updateUser($userId, ['avatar' => $filename]);
        $req->session()->put('avatar', $filename);
        if (!$update) {
            return response()->json(['error' => true, 'message' => 'Có vấn đề khi cập nhật ảnh!']);
        }
        return response()->json(['success' => true, 'message' => 'Cập nhật ảnh thành công!']);
    }
}
