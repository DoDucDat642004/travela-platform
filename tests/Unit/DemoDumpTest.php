<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class DemoDumpTest extends TestCase
{
    public function test_demo_dump_contains_only_synthetic_identity_fields(): void
    {
        $sql = file_get_contents(dirname(__DIR__, 2).'/travela.sql');
        $this->assertNotFalse($sql);
        $this->assertSame(0, preg_match('/\b(?:INSERT|REPLACE)\s+INTO\s+`?(?:sessions|users|password_reset_tokens|momo_payments)\b/i', $sql));
        $this->assertSame(0, preg_match('/[\w.+-]+@(?!example\.test\b)[\w.-]+\.[a-z]{2,}/i', $sql));

        $rules = [
            'tbl_admin' => ['password' => '', 'address' => ''],
            'tbl_users' => [
                'password' => '', 'google_id' => '', 'activation_token' => 'NULL',
                'ipAddress' => '192.0.2.1', 'avatar' => '', 'phoneNumber' => '0000000000',
                'address' => 'Demo Address', 'isActive' => 'n',
            ],
            'tbl_contact' => ['phoneNumber' => '0000000000', 'message' => 'Sample tour inquiry'],
            'tbl_booking' => ['phoneNumber' => '0000000000', 'address' => 'Demo Address'],
            'tbl_checkout' => ['transactionId' => 'NULL'],
        ];

        foreach ($rules as $table => $fields) {
            $pattern = '/^INSERT INTO `'.$table.'` \(([^)]+)\) VALUES\R(.*?);$/ms';
            $this->assertSame(1, preg_match_all($pattern, $sql, $blocks, PREG_SET_ORDER), $table);
            $columns = explode(', ', str_replace('`', '', $blocks[0][1]));
            foreach (preg_split('/,\R/', $blocks[0][2]) as $row) {
                $values = str_getcsv(substr($row, 1, -1), ',', "'", '\\');
                $this->assertCount(count($columns), $values, $table);
                $record = array_combine($columns, array_map('trim', $values));
                foreach ($fields as $field => $expected) {
                    $this->assertTrue(($record[$field] ?? null) === $expected, "$table.$field must be synthetic");
                }
                if (isset($record['email'])) {
                    $this->assertSame(1, preg_match('/^(admin|contact|user)\d+@example\.test$/', $record['email']));
                    $this->assertStringStartsWith('Demo ', $record['fullName'] ?? $record['fullname']);
                }
            }
        }
    }
}
