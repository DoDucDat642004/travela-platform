<?php

namespace App\Support;

use Illuminate\Support\Facades\Hash;

final class PasswordHashVerifier
{
    /**
     * Verify plaintext against bcrypt/argon2 or legacy 32-hex MD5 hash.
     *
     * @return array{valid: bool, needsRehash: bool}
     */
    public static function verify(string $plain, ?string $storedHash): array
    {
        if ($plain === '' || $storedHash === null || $storedHash === '') {
            return ['valid' => false, 'needsRehash' => false];
        }

        if (str_starts_with($storedHash, '$2y$') ||
            str_starts_with($storedHash, '$2a$') ||
            str_starts_with($storedHash, '$2b$') ||
            str_starts_with($storedHash, '$argon2')) {
            $valid = Hash::check($plain, $storedHash);
            return [
                'valid' => $valid,
                'needsRehash' => $valid && Hash::needsRehash($storedHash),
            ];
        }

        if (strlen($storedHash) === 32 && ctype_xdigit($storedHash)) {
            $valid = hash_equals(strtolower($storedHash), md5($plain));
            return [
                'valid' => $valid,
                'needsRehash' => $valid,
            ];
        }

        return ['valid' => false, 'needsRehash' => false];
    }
}
