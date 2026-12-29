<?php

namespace App\Models\admin;

use App\Support\PasswordHashVerifier;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class LoginModel extends Model
{
    use HasFactory;

    protected $table = 'tbl_admin';

    public function login($username, $plainPassword)
    {
        $username = (string) $username;
        $plainPassword = (string) $plainPassword;
        if ($username === '' || $plainPassword === '') {
            return null;
        }

        $admin = DB::table($this->table)
            ->where('username', $username)
            ->first();

        if (!$admin) {
            return null;
        }

        $verification = PasswordHashVerifier::verify($plainPassword, $admin->password ?? null);
        if (!$verification['valid']) {
            return null;
        }

        if ($verification['needsRehash']) {
            $newHash = Hash::make($plainPassword);
            DB::table($this->table)
                ->where('adminId', $admin->adminId)
                ->update(['password' => $newHash]);
            $admin->password = $newHash;
        }

        return $admin;
    }
}
