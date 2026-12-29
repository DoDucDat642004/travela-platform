<?php

namespace Tests\Feature;

use App\Http\Controllers\clients\BookingController;
use App\Http\Controllers\clients\ToursController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SecurityAndBookingRegressionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $connection = DB::connection();
        if (!app()->environment('testing') || $connection->getDriverName() !== 'sqlite'
            || $connection->getDatabaseName() !== ':memory:') {
            throw new \LogicException('Booking fixtures require an in-memory SQLite test database.');
        }

        Schema::dropIfExists('momo_payments');
        (require database_path('migrations/2026_12_29_000002_create_momo_payments.php'))->up();

        Schema::dropIfExists('tbl_contact');
        Schema::dropIfExists('tbl_checkout');
        Schema::dropIfExists('tbl_booking');
        Schema::dropIfExists('tbl_reviews');
        Schema::dropIfExists('tbl_timeline');
        Schema::dropIfExists('tbl_images');
        Schema::dropIfExists('tbl_tours');
        Schema::dropIfExists('tbl_users');
        Schema::dropIfExists('tbl_admin');

        Schema::create('tbl_contact', function (Blueprint $table) {
            $table->increments('contactId');
            $table->string('fullName', 255)->default('');
            $table->string('phoneNumber', 20)->default('');
            $table->string('email', 255)->default('');
            $table->text('message');
            $table->text('replyMessage')->nullable();
            $table->string('isReply', 2)->default('n');
        });

        Schema::create('tbl_users', function (Blueprint $table) {
            $table->increments('userId');
            $table->string('google_id', 50)->default('');
            $table->string('fullName', 255)->default('');
            $table->string('username', 50)->unique();
            $table->string('password', 255);
            $table->string('email', 255);
            $table->string('phoneNumber', 20)->default('');
            $table->string('address', 255)->default('');
            $table->string('ipAddress', 50)->default('');
            $table->string('isActive', 2)->default('n');
            $table->string('status', 2)->nullable();
            $table->string('activation_token', 255)->nullable();
            $table->string('avatar', 255)->default('');
        });

        Schema::create('tbl_admin', function (Blueprint $table) {
            $table->increments('adminId');
            $table->string('username', 255);
            $table->string('fullName', 100)->default('Admin');
            $table->string('password', 255);
            $table->string('email', 255);
            $table->string('address', 255)->default('');
        });

        Schema::create('tbl_tours', function (Blueprint $table) {
            $table->increments('tourId');
            $table->string('title', 255);
            $table->string('time', 255)->default('3 ngày 2 đêm');
            $table->integer('quantity');
            $table->double('priceAdult');
            $table->double('priceChild');
            $table->string('duration', 255)->default('3N2D');
            $table->string('destination', 255)->default('Phú Quốc');
            $table->boolean('availability')->default(true);
            $table->text('description')->nullable();
            $table->string('reviews', 255)->default('');
            $table->string('domain', 2)->default('n');
            $table->date('startDate')->default('2027-02-01');
            $table->date('endDate')->default('2027-02-03');
        });

        Schema::create('tbl_images', function (Blueprint $table) {
            $table->increments('imageId');
            $table->integer('tourId');
            $table->string('imageUrl', 255);
            $table->string('description', 255)->nullable();
        });

        Schema::create('tbl_timeline', function (Blueprint $table) {
            $table->increments('timeLineId');
            $table->integer('tourId');
            $table->string('title', 250);
            $table->text('description');
        });

        Schema::create('tbl_reviews', function (Blueprint $table) {
            $table->increments('reviewId');
            $table->integer('tourId');
            $table->integer('userId');
            $table->float('rating');
            $table->string('comment', 255);
            $table->timestamp('timestamp')->useCurrent();
        });

        Schema::create('tbl_booking', function (Blueprint $table) {
            $table->increments('bookingId');
            $table->integer('tourId');
            $table->integer('userId');
            $table->date('bookingDate')->default('2026-12-29');
            $table->integer('numAdults');
            $table->integer('numChildren');
            $table->double('totalPrice');
            $table->string('bookingStatus', 2)->default('b');
            $table->string('fullName', 255);
            $table->string('email', 255);
            $table->string('phoneNumber', 20);
            $table->string('address', 255);
        });

        Schema::create('tbl_checkout', function (Blueprint $table) {
            $table->increments('checkoutId');
            $table->timestamp('paymentDate')->useCurrent();
            $table->integer('bookingId');
            $table->string('paymentMethod', 255);
            $table->double('amount');
            $table->string('paymentStatus', 10)->default('n');
            $table->string('transactionId', 255)->nullable();
        });
    }

    public function test_psr4_case_sensitive_booking_and_tours_controllers_load_on_linux(): void
    {
        $this->assertTrue(class_exists(BookingController::class));
        $this->assertTrue(class_exists(ToursController::class));
        $bookingController = new BookingController();
        $toursController = new ToursController();
        $this->assertNotNull($bookingController);
        $this->assertNotNull($toursController);
    }

    public function test_unauthenticated_mutations_are_rejected_by_middleware(): void
    {
        $this->post('/create-booking', [])->assertRedirect(route('login'));
        $this->post('/cancel-booking', [])->assertRedirect(route('login'));
        $this->post('/user-profile', [])->assertRedirect(route('login'));
        $this->post('/change-password-profile', [])->assertRedirect(route('login'));
    }

    public function test_booking_computes_server_price_prevents_overbooking_and_keeps_unverified_payment_unpaid(): void
    {
        $userId = DB::table('tbl_users')->insertGetId([
            'username' => 'alice',
            'password' => Hash::make('Secret@123'),
            'email' => 'alice@example.com',
            'isActive' => 'y',
        ]);
        $tourId = DB::table('tbl_tours')->insertGetId([
            'title' => 'Phú Quốc 3N2D',
            'quantity' => 3,
            'priceAdult' => 2000000,
            'priceChild' => 1000000,
            'description' => 'Tour biển đảo',
        ]);

        // Attempt to tamper totalPrice=1 and claim momo-payment without verified callback
        $response = $this->withSession(['username' => 'alice', 'userId' => $userId])
            ->post('/create-booking', [
                'tourId' => $tourId,
                'numAdults' => 2,
                'numChildren' => 1,
                'totalPrice' => 1,
                'payment_hidden' => 'momo-payment',
                'transactionIdMomo' => 'FAKE_TX',
                'fullName' => 'Alice Nguyen',
                'email' => 'alice@example.com',
                'tel' => '0901234567',
                'address' => 'TP.HCM',
            ]);

        $this->assertSame(0, DB::table('tbl_booking')->count());
        $this->assertEquals(3, DB::table('tbl_tours')->where('tourId', $tourId)->value('quantity'));
        $this->post('/create-booking', [
            'tourId' => $tourId, 'numAdults' => 2, 'numChildren' => 1,
            'totalPrice' => 1, 'payment_hidden' => 'office-payment',
            'fullName' => 'Alice Nguyen', 'email' => 'alice@example.com',
            'tel' => '0901234567', 'address' => 'TP.HCM',
        ]);
        $booking = DB::table('tbl_booking')->where('userId', $userId)->first();
        $this->assertNotNull($booking);
        $this->assertEquals(5000000, (float) $booking->totalPrice, 'Server must compute 2*2M + 1*1M = 5M');

        $checkout = DB::table('tbl_checkout')->where('bookingId', $booking->bookingId)->first();
        $this->assertNotNull($checkout);
        $this->assertEquals('n', $checkout->paymentStatus, 'Unverified MoMo transaction must not mark paymentStatus=y');
        $this->assertEquals(0, DB::table('tbl_tours')->where('tourId', $tourId)->value('quantity'));

        // Overbooking when 0 seats remain must fail without creating booking or going negative
        $this->withSession(['username' => 'alice', 'userId' => $userId])
            ->post('/create-booking', [
                'tourId' => $tourId,
                'numAdults' => 1,
                'numChildren' => 0,
                'totalPrice' => 2000000,
                'payment_hidden' => 'office-payment',
                'fullName' => 'Alice Nguyen',
                'email' => 'alice@example.com',
                'tel' => '0901234567',
                'address' => 'TP.HCM',
            ]);

        $this->assertEquals(1, DB::table('tbl_booking')->count());
        $this->assertEquals(0, DB::table('tbl_tours')->where('tourId', $tourId)->value('quantity'));
    }

    public function test_cancel_booking_enforces_ownership_and_prevents_stock_inflation(): void
    {
        $aliceId = DB::table('tbl_users')->insertGetId([
            'username' => 'alice',
            'password' => Hash::make('Secret@123'),
            'email' => 'alice@example.com',
            'isActive' => 'y',
        ]);
        $malloryId = DB::table('tbl_users')->insertGetId([
            'username' => 'mallory',
            'password' => Hash::make('Secret@123'),
            'email' => 'mallory@example.com',
            'isActive' => 'y',
        ]);
        $tourId = DB::table('tbl_tours')->insertGetId([
            'title' => 'Đà Nẵng 3N2D',
            'quantity' => 5,
            'priceAdult' => 1500000,
            'priceChild' => 800000,
            'description' => 'Tour miền Trung',
        ]);
        $bookingId = DB::table('tbl_booking')->insertGetId([
            'tourId' => $tourId,
            'userId' => $aliceId,
            'numAdults' => 2,
            'numChildren' => 0,
            'totalPrice' => 3000000,
            'bookingStatus' => 'b',
            'fullName' => 'Alice',
            'email' => 'alice@example.com',
            'phoneNumber' => '0901234567',
            'address' => 'HCM',
        ]);

        // Mallory tries to cancel Alice's booking with inflated quantity__adults=999
        $this->withSession(['username' => 'mallory', 'userId' => $malloryId])
            ->post('/cancel-booking', [
                'bookingId' => $bookingId,
                'tourId' => $tourId,
                'quantity__adults' => 999,
                'quantity__children' => 999,
            ]);

        $this->assertEquals('b', DB::table('tbl_booking')->where('bookingId', $bookingId)->value('bookingStatus'));
        $this->assertEquals(5, DB::table('tbl_tours')->where('tourId', $tourId)->value('quantity'));

        // Alice cancels her own booking twice, passing tampered 999 seats: stock must restore only +2 once (to 7)
        $this->withSession(['username' => 'alice', 'userId' => $aliceId])
            ->post('/cancel-booking', [
                'bookingId' => $bookingId,
                'tourId' => $tourId,
                'quantity__adults' => 999,
                'quantity__children' => 999,
            ]);
        $this->withSession(['username' => 'alice', 'userId' => $aliceId])
            ->post('/cancel-booking', [
                'bookingId' => $bookingId,
                'tourId' => $tourId,
                'quantity__adults' => 999,
                'quantity__children' => 999,
            ]);

        $this->assertEquals('c', DB::table('tbl_booking')->where('bookingId', $bookingId)->value('bookingStatus'));
        $this->assertEquals(7, DB::table('tbl_tours')->where('tourId', $tourId)->value('quantity'));
    }

    public function test_bcrypt_hashing_legacy_md5_upgrade_and_inactive_or_banned_login_rejection(): void
    {
        // Legacy MD5 active user should transparently upgrade to bcrypt on login
        DB::table('tbl_users')->insert([
            'username' => 'legacy_user',
            'password' => md5('LegacyPass123'),
            'email' => 'legacy@example.com',
            'isActive' => 'y',
            'status' => null,
        ]);

        $res = $this->postJson('/login', ['username' => 'legacy_user', 'password' => 'LegacyPass123']);
        $res->assertJson(['success' => true]);

        $upgradedHash = DB::table('tbl_users')->where('username', 'legacy_user')->value('password');
        $this->assertTrue(Hash::check('LegacyPass123', $upgradedHash), 'Legacy MD5 hash must upgrade to bcrypt');

        // Banned user must be denied login even with valid password
        DB::table('tbl_users')->insert([
            'username' => 'banned_user',
            'password' => Hash::make('ValidPass123'),
            'email' => 'banned@example.com',
            'isActive' => 'y',
            'status' => 'b',
        ]);
        $bannedRes = $this->postJson('/login', ['username' => 'banned_user', 'password' => 'ValidPass123']);
        $bannedRes->assertJson(['success' => false]);

        // Unactivated user must be denied login
        DB::table('tbl_users')->insert([
            'username' => 'inactive_user',
            'password' => Hash::make('ValidPass123'),
            'email' => 'inactive@example.com',
            'isActive' => 'n',
            'status' => null,
        ]);
        $inactiveRes = $this->postJson('/login', ['username' => 'inactive_user', 'password' => 'ValidPass123']);
        $inactiveRes->assertJson(['success' => false]);
    }

    public function test_momo_payment_uses_server_price_and_callback_verifies_hmac_signature(): void
    {
        config([
            'services.momo.endpoint' => 'https://test-payment.momo.vn/v2/gateway/api/create',
            'services.momo.partner_code' => 'MOMO_TEST',
            'services.momo.access_key' => 'ACCESS_TEST',
            'services.momo.secret_key' => 'SECRET_KEY_TEST_2026',
            'services.momo.redirect_url' => 'http://localhost/momo-callback',
            'services.momo.ipn_url' => 'http://localhost/momo-ipn',
        ]);

        $userId = DB::table('tbl_users')->insertGetId([
            'username' => 'bob',
            'password' => Hash::make('Secret@123'),
            'email' => 'bob@example.com',
            'isActive' => 'y',
        ]);
        $tourId = DB::table('tbl_tours')->insertGetId([
            'title' => 'Hạ Long 3N2D',
            'quantity' => 10,
            'priceAdult' => 3200000,
            'priceChild' => 1600000,
            'description' => 'Vịnh Hạ Long',
        ]);

        \Illuminate\Support\Facades\Http::fake([
            'https://test-payment.momo.vn/*' => \Illuminate\Support\Facades\Http::response([
                'payUrl' => 'https://test-payment.momo.vn/pay/tx123',
            ], 200),
        ]);

        $payRes = $this->withSession(['username' => 'bob', 'userId' => $userId])
            ->postJson('/create-momo-payment', [
                'tourId' => $tourId,
                'numAdults' => 2,
                'numChildren' => 1,
            ]);

        $payRes->assertStatus(200)->assertJson([
            'payUrl' => 'https://test-payment.momo.vn/pay/tx123',
            'amount' => 8000000,
        ]);

        // Forged callback signature must NOT register verified payment
        $this->withSession([
            'username' => 'bob',
            'userId' => $userId,
            'tourId' => $tourId,
            'momo_expected_amount' => 8000000,
        ])->get('/momo-callback?' . http_build_query([
            'partnerCode' => 'MOMO_TEST',
            'orderId' => 'ORD1',
            'requestId' => 'REQ1',
            'amount' => '8000000',
            'orderInfo' => 'Tour',
            'orderType' => 'momo_wallet',
            'transId' => 'TX_FORGED',
            'resultCode' => '0',
            'message' => 'Success',
            'payType' => 'qr',
            'responseTime' => '1735450000',
            'extraData' => '',
            'signature' => 'bad_signature',
        ]));

        $this->assertNull(DB::table('momo_payments')->value('transaction_id'));

        // Valid HMAC-SHA256 callback registers verified payment so booking marks paymentStatus = 'y'
        $intent = DB::table('momo_payments')->first();
        $params = [
            'amount' => '8000000',
            'extraData' => '',
            'message' => 'Success',
            'orderId' => $intent->order_id,
            'orderInfo' => 'Tour',
            'orderType' => 'momo_wallet',
            'partnerCode' => 'MOMO_TEST',
            'payType' => 'qr',
            'requestId' => $intent->request_id,
            'responseTime' => '1735450001',
            'resultCode' => '0',
            'transId' => 'TX_VALID_999',
        ];
        $rawHash = 'accessKey=ACCESS_TEST'
            . '&amount=' . $params['amount']
            . '&extraData=' . $params['extraData']
            . '&message=' . $params['message']
            . '&orderId=' . $params['orderId']
            . '&orderInfo=' . $params['orderInfo']
            . '&orderType=' . $params['orderType']
            . '&partnerCode=' . $params['partnerCode']
            . '&payType=' . $params['payType']
            . '&requestId=' . $params['requestId']
            . '&responseTime=' . $params['responseTime']
            . '&resultCode=' . $params['resultCode']
            . '&transId=' . $params['transId'];
        $params['signature'] = hash_hmac('sha256', $rawHash, 'SECRET_KEY_TEST_2026');

        $this->withSession([
            'username' => 'bob',
            'userId' => $userId,
            'tourId' => $tourId,
            'momo_expected_amount' => 8000000,
        ])->get('/momo-callback?' . http_build_query($params))
            ->assertOk()->assertSee('TX_VALID_999');

        $this->assertSame('TX_VALID_999', DB::table('momo_payments')->value('transaction_id'));
        $form = [
            'tourId' => $tourId, 'numAdults' => 2, 'numChildren' => 1,
            'payment_hidden' => 'momo-payment', 'transactionIdMomo' => 'TX_VALID_999',
            'fullName' => 'Bob', 'email' => 'bob@example.com',
            'tel' => '0901234567', 'address' => 'TP.HCM',
        ];
        $this->post('/create-booking', $form);
        $this->post('/create-booking', $form);
        $this->assertSame(1, DB::table('tbl_booking')->count());
        $this->assertSame('y', DB::table('tbl_checkout')->value('paymentStatus'));
        $this->assertEquals(7, DB::table('tbl_tours')->value('quantity'));
    }

    public function test_html_sanitizer_strips_scripts_and_event_handlers_while_preserving_safe_formatting(): void
    {
        $dirty = '<p onclick="alert(1)">Tour <strong>Phú Quốc</strong><script>alert("xss")</script><a href="javascript:evil()">bad</a></p>';
        $clean = \App\Support\HtmlSanitizer::clean($dirty);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringContainsString('<strong>Phú Quốc</strong>', $clean);
    }

    public function test_logout_requires_post_and_keeps_the_other_role_signed_in(): void
    {
        $this->withSession(['admin' => 'manager', 'username' => 'client', 'userId' => 7]);
        $this->get(route('logout'))->assertStatus(405);
        $this->get(route('admin.logout'))->assertStatus(405);
        $this->post(route('logout'))->assertRedirect(route('home'))
            ->assertSessionMissing('username')->assertSessionMissing('userId')
            ->assertSessionHas('admin', 'manager');

        $this->withSession(['username' => 'client']);
        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'))
            ->assertSessionMissing('admin')->assertSessionHas('username', 'client');
    }

    public function test_logout_rejects_requests_without_a_csrf_token(): void
    {
        // Laravel bypasses CSRF while the application environment is testing.
        $this->app->instance('env', 'local');
        try {
            $this->withSession(['admin' => 'manager', 'username' => 'client']);
            $this->post(route('admin.logout'))->assertStatus(419)->assertSessionHas('admin', 'manager');
            $this->post(route('logout'))->assertStatus(419)->assertSessionHas('username', 'client');

            $this->post(route('logout'), ['_token' => session()->token()])
                ->assertRedirect(route('home'))->assertSessionMissing('username');
            $this->post(route('admin.logout'), ['_token' => session()->token()])
                ->assertRedirect(route('admin.login'))->assertSessionMissing('admin');
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_only_one_provider_loads_routes(): void
    {
        $this->assertCount(1, $this->app->getProviders(
            \Illuminate\Foundation\Support\Providers\RouteServiceProvider::class
        ));
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('admin.login'));
        $this->assertNotNull(\Illuminate\Support\Facades\RateLimiter::limiter('api'));
    }

    public function test_admin_login_accepts_punctuation_without_dashboard_scripts(): void
    {
        $password = "travel-'".bin2hex(random_bytes(8));
        DB::table('tbl_admin')->insert([
            'username' => 'manager',
            'email' => 'manager@example.test',
            'password' => Hash::make($password),
        ]);

        $this->get(route('admin.login'))->assertOk()
            ->assertSee('autocomplete="current-password"', false)
            ->assertDontSee('custom-js.js', false)
            ->assertDontSee('cdnjs.cloudflare.com', false);

        $this->post(route('admin.login-account'), ['username' => 'manager', 'password' => $password])
            ->assertRedirect(route('admin.dashboard'))->assertSessionHas('admin', 'manager');
    }

    public function test_admin_logout_notification_is_rendered_once_after_redirect(): void
    {
        $this->withSession(['admin' => 'manager'])->post(route('admin.logout'))
            ->assertRedirect(route('admin.login'));
        $page = $this->get(route('admin.login'))->assertOk();
        foreach (['flasher.min.js', 'flasher-toastr.min.js', 'toastr.min.js', 'toastr.min.css'] as $asset) {
            $this->assertFileExists(public_path("vendor/flasher/$asset"));
        }
        $page->assertSee('flasher.min.js', false);
        $message = 'Đăng xuất thành công!';
        $encoded = trim(json_encode($message, JSON_THROW_ON_ERROR), '"');
        $this->assertTrue(str_contains($page->getContent(), $message)
            || str_contains($page->getContent(), $encoded), 'Missing logout message');
        $this->get(route('admin.login'))->assertOk()
            ->assertDontSee($message, false)->assertDontSee($encoded, false);
    }

    public function test_empty_dashboard_has_no_revenue_or_ranked_tours(): void
    {
        $response = $this->withSession(['admin' => 'manager'])
            ->get(route('admin.dashboard'))->assertOk();

        $this->assertSame(0.0, $response->viewData('summary')['totalAmount']);
        $this->assertSame(array_fill(0, 12, 0), $response->viewData('revenue'));
        $this->assertSame([], $response->viewData('paymentStatus'));
        $this->assertCount(0, $response->viewData('toursBooked'));
    }

    public function test_admin_dashboard_renders_analytics_with_seeded_data(): void
    {
        $u1 = DB::table('tbl_users')->insertGetId([
            'username' => 'user1',
            'password' => Hash::make('Secret@123'),
            'email' => 'u1@example.test',
            'isActive' => 'y',
        ]);
        $u2 = DB::table('tbl_users')->insertGetId([
            'username' => 'user2',
            'password' => Hash::make('Secret@123'),
            'email' => 'u2@example.test',
            'isActive' => 'y',
        ]);

        $tNorth = DB::table('tbl_tours')->insertGetId([
            'title' => 'Hà Nội - Hạ Long 3N2D',
            'quantity' => 12,
            'priceAdult' => 2500000,
            'priceChild' => 1200000,
            'domain' => 'b',
            'availability' => 1,
        ]);
        $tCentral = DB::table('tbl_tours')->insertGetId([
            'title' => 'Đà Nẵng - Hội An 4N3D',
            'quantity' => 20,
            'priceAdult' => 3000000,
            'priceChild' => 1500000,
            'domain' => 't',
            'availability' => 1,
        ]);
        $tSouth = DB::table('tbl_tours')->insertGetId([
            'title' => 'Phú Quốc 3N2D',
            'quantity' => 8,
            'priceAdult' => 3600000,
            'priceChild' => 1800000,
            'domain' => 'n',
            'availability' => 1,
        ]);

        $bJan = DB::table('tbl_booking')->insertGetId([
            'tourId' => $tNorth,
            'userId' => $u1,
            'bookingDate' => '2026-01-15',
            'numAdults' => 2,
            'numChildren' => 1,
            'totalPrice' => 6200000,
            'bookingStatus' => 'y',
            'fullName' => 'Nguyen Van A',
            'email' => 'u1@example.test',
            'phoneNumber' => '0901111111',
            'address' => 'Ha Noi',
        ]);
        $bApril = DB::table('tbl_booking')->insertGetId([
            'tourId' => $tCentral,
            'userId' => $u1,
            'bookingDate' => '2026-04-30',
            'numAdults' => 3,
            'numChildren' => 0,
            'totalPrice' => 9000000,
            'bookingStatus' => 'y',
            'fullName' => 'Nguyen Van A',
            'email' => 'u1@example.test',
            'phoneNumber' => '0901111111',
            'address' => 'Da Nang',
        ]);
        $bMay2 = DB::table('tbl_booking')->insertGetId([
            'tourId' => $tSouth,
            'userId' => $u2,
            'bookingDate' => '2026-05-20',
            'numAdults' => 2,
            'numChildren' => 2,
            'totalPrice' => 10800000,
            'bookingStatus' => 'y',
            'fullName' => 'Tran Thi B',
            'email' => 'u2@example.test',
            'phoneNumber' => '0902222222',
            'address' => 'TP.HCM',
        ]);
        $bPending = DB::table('tbl_booking')->insertGetId([
            'tourId' => $tSouth,
            'userId' => $u2,
            'bookingDate' => '2026-12-28',
            'numAdults' => 1,
            'numChildren' => 0,
            'totalPrice' => 3600000,
            'bookingStatus' => 'b',
            'fullName' => 'Le Pending',
            'email' => 'pending@example.test',
            'phoneNumber' => '0903333333',
            'address' => 'Can Tho',
        ]);

        DB::table('tbl_checkout')->insert([
            ['bookingId' => $bJan, 'paymentDate' => '2026-01-20 10:00:00', 'paymentMethod' => 'momo-payment', 'amount' => 6200000, 'paymentStatus' => 'y'],
            ['bookingId' => $bApril, 'paymentDate' => '2026-05-11 10:00:00', 'paymentMethod' => 'paypal-payment', 'amount' => 9000000, 'paymentStatus' => 'y'],
            ['bookingId' => $bMay2, 'paymentDate' => '2026-05-22 10:00:00', 'paymentMethod' => 'office-payment', 'amount' => 10800000, 'paymentStatus' => 'n'],
        ]);

        $response = $this->withSession(['admin' => 'manager'])
            ->get(route('admin.dashboard'))
            ->assertOk();

        $summary = $response->viewData('summary');
        $this->assertSame(2, $summary['userCount']);
        $this->assertSame(4, $summary['countBooking']);
        $this->assertSame(5, (int) $response->viewData('toursBooked')->first()->booked_quantity);
        $this->assertSame($summary['totalAmount'], array_sum($response->viewData('revenue')));
        $response->assertSee('15.200.000 vnđ', false)
            ->assertSee('Le Pending', false)
            ->assertSee('Hà Nội - Hạ Long 3N2D', false)
            ->assertSee(route('admin.booking-detail', ['id' => $bPending]), false)
            ->assertSee('data-revenue-per-month="[6200000,0,0,0,9000000,0,0,0,0,0,0,0]"', false)
            ->assertSee('data-chart-values="[1,1,1]"', false)
            ->assertDontSee('2,500', false)
            ->assertDontSee('_echarts_instance_', false)
            ->assertDontSee('cdnjs.cloudflare.com', false);

        $this->assertSame(
            [6200000.0, 0, 0, 0, 9000000.0, 0, 0, 0, 0, 0, 0, 0],
            (new \App\Models\admin\DashboardModel())->getRevenuePerMonth()
        );

        DB::table('tbl_booking')->where('bookingId', $bPending)->update(['bookingStatus' => 'c']);
        $dashboard = new \App\Models\admin\DashboardModel();
        $this->assertSame(3, $dashboard->getSummary()['countBooking']);
        $this->assertSame(4, (int) $dashboard->getMostTourBooked()->first()->booked_quantity);
        $this->assertCount(0, $dashboard->getNewBooking());
    }

    public function test_flasher_toastr_replaces_abandoned_yoeunes_toastr_and_renders_notifications(): void
    {
        $composerJson = json_decode(file_get_contents(base_path('composer.json')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertArrayHasKey('php-flasher/flasher-toastr-laravel', $composerJson['require']);
        $this->assertArrayNotHasKey('yoeunes/toastr', $composerJson['require']);

        $composerLock = json_decode(file_get_contents(base_path('composer.lock')), true, 512, JSON_THROW_ON_ERROR);
        $lockedNames = array_column($composerLock['packages'] ?? [], 'name');
        $this->assertContains('php-flasher/flasher-toastr-laravel', $lockedNames);
        $this->assertNotContains('yoeunes/toastr', $lockedNames);

        $successEnv = toastr()->success('Đăng xuất thành công!', [], 'Thông báo');
        $errorEnv = toastr()->error('Vui lòng đăng nhập để thực hiện.', [], 'Thông báo');

        $this->assertSame('success', $successEnv->getType());
        $this->assertSame('Thông báo', $successEnv->getTitle());
        $this->assertSame('Đăng xuất thành công!', $successEnv->getMessage());
        $this->assertSame('error', $errorEnv->getType());
        $this->assertSame('Thông báo', $errorEnv->getTitle());
        $this->assertSame('Vui lòng đăng nhập để thực hiện.', $errorEnv->getMessage());
    }
}
