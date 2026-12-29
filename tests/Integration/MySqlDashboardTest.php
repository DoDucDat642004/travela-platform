<?php

namespace Tests\Integration;

use App\Models\admin\DashboardModel;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

final class MySqlDashboardTest extends TestCase
{
    public function test_receipts_keep_their_month_after_metadata_edits_and_retries(): void
    {
        $port = (int) getenv('MYSQL_TEST_PORT');
        $this->assertGreaterThan(0, $port, 'Set MYSQL_TEST_PORT to a disposable local MySQL service.');
        $this->assertTrue(app()->environment('testing'));
        $password = (string) getenv('MYSQL_TEST_PASSWORD');
        $server = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4", 'root', $password);
        $database = 'dashboard_test_'.bin2hex(random_bytes(8));
        $server->exec("CREATE DATABASE `$database` CHARACTER SET utf8mb4");
        try {
            config(['database.connections.dashboard_test' => [
                'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => $port,
                'database' => $database, 'username' => 'root', 'password' => $password,
                'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true,
            ]]);
            DB::setDefaultConnection('dashboard_test');

            // Import only DDL. Never execute USE, CREATE DATABASE or historical seed rows.
            $sql = file_get_contents(base_path('travela.sql'));
            preg_match_all('/^(?:CREATE|ALTER) TABLE .*?;[ \t]*\r?$/ms', $sql, $statements);
            foreach ($statements[0] as $statement) {
                DB::unprepared($statement);
            }
            $this->assertSame(0, DB::table('tbl_users')->count());
            $this->seedBooking();
            $this->assertStringNotContainsString('on update', $this->dateAttributes());

            // Reproduce the old dump on a populated table before applying the upgrade.
            DB::statement('ALTER TABLE tbl_checkout MODIFY paymentDate TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
            $this->assertStringContainsString('on update', $this->dateAttributes());
            foreach (glob(database_path('migrations/2026_12_29_*.php')) as $path) {
                (require $path)->up();
            }
            $this->assertStringNotContainsString('on update', $this->dateAttributes());

            $checkout = DB::table('tbl_checkout')->where('bookingId', 1);
            $checkout->update(['transactionId' => 'updated-reference']);
            $this->assertSame('2026-01-20 10:00:00', $checkout->value('paymentDate'));
            $this->withSession(['admin' => 'manager'])->get(route('admin.dashboard'))
                ->assertOk()->assertSee('6.200.000 vnđ', false)
                ->assertSee('data-revenue-per-month="[6200000,0,0,0,0,0,0,0,0,0,0,0]"', false);

            DB::statement("SET timestamp = UNIX_TIMESTAMP('2026-05-11 10:00:00')");
            $this->postJson(route('admin.received'), ['bookingId' => 2])->assertOk();
            DB::statement("SET timestamp = UNIX_TIMESTAMP('2026-06-01 10:00:00')");
            $this->postJson(route('admin.received'), ['bookingId' => 2])->assertStatus(409);
            $this->assertSame('2026-05-11 10:00:00', DB::table('tbl_checkout')->where('bookingId', 2)->value('paymentDate'));
            $dashboard = new DashboardModel();
            $this->assertSame(9000000.0, $dashboard->getRevenuePerMonth()[4]);
            $this->assertSame(15200000.0, $dashboard->getSummary()['totalAmount']);
            $this->assertSame(15200000.0, array_sum($dashboard->getRevenuePerMonth()));
        } finally {
            DB::purge('dashboard_test');
            $server->exec("DROP DATABASE `$database`");
        }
    }

    private function dateAttributes(): string
    {
        return strtolower(DB::selectOne("SHOW COLUMNS FROM tbl_checkout LIKE 'paymentDate'")->Extra);
    }

    private function seedBooking(): void
    {
        DB::table('tbl_users')->insert([
            'userId' => 1, 'google_id' => '', 'fullname' => 'Test', 'username' => 'tester',
            'email' => 'test@example.test', 'password' => 'disabled',
        ]);
        DB::table('tbl_tours')->insert([
            'tourId' => 1, 'title' => 'Test tour', 'time' => '08:00', 'quantity' => 12,
            'priceAdult' => 6200000, 'priceChild' => 0, 'duration' => '1 day',
            'destination' => 'Test', 'availability' => 1, 'description' => '', 'reviews' => '',
        ]);
        foreach ([1 => 6200000, 2 => 9000000] as $id => $amount) {
            DB::table('tbl_booking')->insert([
                'bookingId' => $id, 'tourId' => 1, 'userId' => 1, 'bookingDate' => '2026-01-01',
                'numAdults' => 1, 'numChildren' => 0, 'totalPrice' => $amount, 'bookingStatus' => 'y',
                'fullName' => 'Test', 'email' => 'test@example.test', 'phoneNumber' => '0000000000', 'address' => 'Test',
            ]);
            DB::table('tbl_checkout')->insert([
                'bookingId' => $id, 'paymentMethod' => 'office-payment', 'amount' => $amount,
                'paymentDate' => '2026-01-20 10:00:00', 'paymentStatus' => $id === 1 ? 'y' : 'n',
            ]);
        }
    }
}
