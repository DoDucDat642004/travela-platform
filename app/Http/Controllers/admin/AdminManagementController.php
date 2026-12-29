<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\admin\AdminModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AdminManagementController extends Controller
{
    private $admin;

    public function __construct()
    {
        $this->admin = new AdminModel();
    }

    public function index()
    {
        $title = 'Quản lý Admin';
        $admin = $this->admin->getAdmin();
        return view('admin.profile-admin', compact('title', 'admin'));
    }

    public function updateAdmin(Request $request)
    {
        $validated = $request->validate([
            'fullName' => 'required|string|max:100',
            'email' => 'required|email|max:255',
            'address' => 'nullable|string|max:255',
            'password' => 'nullable|string',
        ]);

        $admin = $this->admin->getAdmin();
        if (!$admin) {
            return response()->json(['success' => false, 'message' => 'Không tìm thấy tài khoản quản trị!'], 404);
        }

        $dataUpdate = [
            'fullName' => $validated['fullName'],
            'email' => $validated['email'],
            'address' => $validated['address'] ?? '',
        ];

        $rawPassword = (string) ($validated['password'] ?? '');
        if ($rawPassword !== '' && $rawPassword !== ($admin->password ?? '')) {
            $dataUpdate['password'] = Hash::make($rawPassword);
        }

        $update = $this->admin->updateAdmin($dataUpdate);
        $newinfo = $this->admin->getAdmin();
        if ($newinfo) {
            unset($newinfo->password);
        }

        if ($update) {
            return response()->json([
                'success' => true,
                'data' => $newinfo,
            ]);
        }

        return response()->json(['success' => false, 'message' => 'Không có thông tin nào thay đổi!']);
    }

    public function updateAvatar(Request $req)
    {
        $req->validate([
            'avatarAdmin' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:5120',
        ]);

        $avatar = $req->file('avatarAdmin');
        $filename = 'avt_admin.jpg';
        $targetDir = public_path('admin/assets/images/user-profile');
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }
        $existingPath = $targetDir . DIRECTORY_SEPARATOR . $filename;
        if (is_file($existingPath)) {
            unlink($existingPath);
        }

        $update = $avatar->move($targetDir, $filename);
        if (!$update) {
            return response()->json(['error' => true, 'message' => 'Có vấn đề khi cập nhật ảnh!']);
        }
        return response()->json(['success' => true, 'message' => 'Cập nhật ảnh thành công!']);
    }
}
