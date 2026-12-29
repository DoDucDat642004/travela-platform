<?php

namespace App\Models\clients;

use App\Support\PasswordHashVerifier;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class Login extends Model
{
    use HasFactory;

    protected $table = 'tbl_users';

    public function registerAcount($data)
    {
        $userId = DB::table($this->table)->insertGetId($data);
        if ($userId) {
            return DB::table($this->table)->where('userId', $userId)->first();
        }
        return null;
    }

    public function checkUserExist($username, $email): bool
    {
        return DB::table($this->table)
            ->where('username', $username)
            ->orWhere('email', $email)
            ->exists();
    }

    public function getUserByToken($token)
    {
        return DB::table($this->table)->where('activation_token', $token)->first();
    }

    public function activateUserAccount($token)
    {
        return DB::table($this->table)
            ->where('activation_token', $token)
            ->update(['activation_token' => null, 'isActive' => 'y']);
    }

    public function login($account)
    {
        $username = (string) ($account['username'] ?? '');
        $plainPassword = (string) ($account['plain_password'] ?? '');
        if ($username === '' || $plainPassword === '') {
            return null;
        }

        $user = DB::table($this->table)
            ->where('username', $username)
            ->first();

        if (!$user) {
            return null;
        }

        // Enforce active account and block banned ('b') or deleted ('d') accounts.
        if (($user->isActive ?? 'n') !== 'y' || in_array($user->status ?? null, ['b', 'd'], true)) {
            return null;
        }

        $verification = PasswordHashVerifier::verify($plainPassword, $user->password ?? null);
        if (!$verification['valid']) {
            return null;
        }

        if ($verification['needsRehash']) {
            $newHash = Hash::make($plainPassword);
            DB::table($this->table)
                ->where('userId', $user->userId)
                ->update(['password' => $newHash]);
            $user->password = $newHash;
        }

        return $user;
    }

    public function checkUserExistGoogle($google_id)
    {
        return DB::table($this->table)
            ->where('google_id', $google_id)
            ->first();
    }
}
