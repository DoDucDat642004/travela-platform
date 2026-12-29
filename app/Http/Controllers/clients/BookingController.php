<?php

namespace App\Http\Controllers\clients;

use App\Http\Controllers\Controller;
use App\Models\clients\Booking;
use App\Models\clients\Checkout;
use App\Models\clients\Tours;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class BookingController extends Controller
{
    private $tour;
    private $booking;
    private $checkout;

    public function __construct()
    {
        parent::__construct();
        $this->tour = new Tours();
        $this->booking = new Booking();
        $this->checkout = new Checkout();
    }

    public function index($id)
    {
        $title = 'Đặt Tour';
        $tour = $this->tour->getTourDetail($id);
        abort_if(!$tour, 404);
        $transIdMomo = null;
        return view('clients.booking', compact('title', 'tour', 'transIdMomo'));
    }

    public function createBooking(Request $req)
    {
        $userId = (int) $this->getUserId();
        if ($userId <= 0) {
            return redirect()->route('login');
        }

        $validated = $req->validate([
            'tourId' => 'required|integer|min:1',
            'numAdults' => 'required|integer|min:1',
            'numChildren' => 'nullable|integer|min:0',
            'fullName' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'tel' => 'required|string|max:20',
            'address' => 'required|string|max:255',
            'payment_hidden' => 'required|string|max:64',
        ]);

        $tourId = (int) $validated['tourId'];
        $numAdults = (int) $validated['numAdults'];
        $numChildren = (int) ($validated['numChildren'] ?? 0);
        $totalGuests = $numAdults + $numChildren;
        $paymentMethod = (string) $validated['payment_hidden'];

        try {
            DB::transaction(function () use ($req, $userId, $tourId, $numAdults, $numChildren, $totalGuests, $paymentMethod, $validated) {
                $tour = DB::table('tbl_tours')
                    ->where('tourId', $tourId)
                    ->where('availability', 1)
                    ->lockForUpdate()
                    ->first();

                if (!$tour) {
                    throw new \RuntimeException('Tour không tồn tại hoặc đã ngừng nhận khách.');
                }

                $decremented = DB::table('tbl_tours')
                    ->where('tourId', $tourId)
                    ->where('availability', 1)
                    ->where('quantity', '>=', $totalGuests)
                    ->decrement('quantity', $totalGuests);

                if ($decremented !== 1) {
                    throw new \RuntimeException('Số chỗ còn lại không đủ cho yêu cầu đặt tour.');
                }

                $computedTotal = ($numAdults * (float) $tour->priceAdult) + ($numChildren * (float) $tour->priceChild);

                $paymentStatus = 'n';
                $transactionId = null;
                if ($paymentMethod === 'momo-payment') {
                    $candidateTx = (string) $req->input('transactionIdMomo', '');
                    $receipt = DB::table('momo_payments')
                        ->where('transaction_id', $candidateTx)
                        ->where('user_id', $userId)->where('tour_id', $tourId)
                        ->where('adults', $numAdults)->where('children', $numChildren)
                        ->where('amount', (int) round($computedTotal))
                        ->whereNull('booking_id')->lockForUpdate()->first();
                    if (!$receipt) {
                        throw new \DomainException('Không tìm thấy giao dịch MoMo hợp lệ chưa sử dụng.');
                    }
                    $paymentStatus = 'y';
                    $transactionId = $candidateTx;
                } elseif ($paymentMethod === 'paypal-payment') {
                    $candidatePaypal = trim((string) $req->input('transactionIdPaypal', ''));
                    if ($candidatePaypal !== '') {
                        $transactionId = $candidatePaypal;
                    }
                }

                $bookingId = $this->booking->createBooking([
                    'tourId' => $tourId,
                    'userId' => $userId,
                    'address' => $validated['address'],
                    'fullName' => $validated['fullName'],
                    'email' => $validated['email'],
                    'numAdults' => $numAdults,
                    'numChildren' => $numChildren,
                    'phoneNumber' => $validated['tel'],
                    'totalPrice' => $computedTotal,
                    'bookingStatus' => 'b',
                ]);

                if (isset($receipt)) {
                    $claimed = DB::table('momo_payments')->where('order_id', $receipt->order_id)
                        ->whereNull('booking_id')->update(['booking_id' => $bookingId, 'updated_at' => now()]);
                    if ($claimed !== 1) {
                        throw new \DomainException('Giao dịch đã được sử dụng.');
                    }
                }

                $checkoutId = $this->checkout->createCheckout([
                    'bookingId' => $bookingId,
                    'paymentMethod' => $paymentMethod,
                    'amount' => $computedTotal,
                    'paymentStatus' => $paymentStatus,
                    'transactionId' => $transactionId,
                ]);

                if (empty($bookingId) || empty($checkoutId)) {
                    throw new \RuntimeException('Không thể khởi tạo thông tin thanh toán.');
                }
            });
        } catch (\Throwable $e) {
            report($e);
            toastr()->error($e instanceof \DomainException ? $e->getMessage() : 'Không thể đặt tour. Vui lòng kiểm tra lại.');
            return redirect()->back();
        }

        toastr()->success('Đặt tour thành công!');
        return redirect()->route('tours');
    }

    public function createMomoPayment(Request $request)
    {
        $validated = $request->validate([
            'tourId' => 'required|integer|min:1',
            'numAdults' => 'required|integer|min:1',
            'numChildren' => 'required|integer|min:0',
        ]);

        $tourId = (int) $validated['tourId'];
        $numAdults = (int) ($validated['numAdults'] ?? 1);
        $numChildren = (int) ($validated['numChildren'] ?? 0);

        $tour = DB::table('tbl_tours')
            ->where('tourId', $tourId)
            ->where('availability', 1)
            ->first();

        if (!$tour) {
            return response()->json(['error' => 'Tour không tồn tại hoặc không khả dụng.'], 404);
        }

        $amount = (int) round(($numAdults * (float) $tour->priceAdult) + ($numChildren * (float) $tour->priceChild));
        if ($amount <= 0) {
            return response()->json(['error' => 'Số tiền thanh toán không hợp lệ.'], 422);
        }

        $userId = (int) $this->getUserId();
        abort_if($userId <= 0, 401);
        abort_if($numAdults + $numChildren > $tour->quantity, 422, 'Không đủ chỗ.');

        try {
            $endpoint = (string) config('services.momo.endpoint');
            $partnerCode = (string) config('services.momo.partner_code');
            $accessKey = (string) config('services.momo.access_key');
            $secretKey = (string) config('services.momo.secret_key');
            $redirectUrl = (string) config('services.momo.redirect_url');
            $ipnUrl = (string) config('services.momo.ipn_url');

            if (in_array('', [$endpoint, $partnerCode, $accessKey, $secretKey, $redirectUrl, $ipnUrl], true)) {
                throw new \RuntimeException('MoMo payment configuration is incomplete.');
            }

            $orderInfo = 'Thanh toán đơn hàng tour #' . $tourId;
            $requestId = bin2hex(random_bytes(16));
            $orderId = bin2hex(random_bytes(16));
            DB::table('momo_payments')->insert([
                'order_id' => $orderId, 'request_id' => $requestId,
                'user_id' => $userId, 'tour_id' => $tourId, 'amount' => $amount,
                'adults' => $numAdults, 'children' => $numChildren,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $extraData = '';
            $requestType = 'payWithATM';

            $rawHash = 'accessKey=' . $accessKey
                . '&amount=' . $amount
                . '&extraData=' . $extraData
                . '&ipnUrl=' . $ipnUrl
                . '&orderId=' . $orderId
                . '&orderInfo=' . $orderInfo
                . '&partnerCode=' . $partnerCode
                . '&redirectUrl=' . $redirectUrl
                . '&requestId=' . $requestId
                . '&requestType=' . $requestType;

            $signature = hash_hmac('sha256', $rawHash, $secretKey);

            $data = [
                'partnerCode' => $partnerCode,
                'partnerName' => 'Travela',
                'storeId' => 'TravelaStore',
                'requestId' => $requestId,
                'amount' => $amount,
                'orderId' => $orderId,
                'orderInfo' => $orderInfo,
                'redirectUrl' => $redirectUrl,
                'ipnUrl' => $ipnUrl,
                'lang' => 'vi',
                'extraData' => $extraData,
                'requestType' => $requestType,
                'signature' => $signature,
            ];

            $response = Http::post($endpoint, $data);
            if ($response->successful()) {
                $body = $response->json();
                if (isset($body['payUrl'])) {
                    return response()->json(['payUrl' => $body['payUrl'], 'amount' => $amount]);
                }
                return response()->json(['error' => 'Invalid response from MoMo'], 400);
            }

            return response()->json(['error' => 'Lỗi kết nối với MoMo'], 502);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Đã xảy ra lỗi khi khởi tạo thanh toán MoMo'], 500);
        }
    }

    public function handlePaymentMomoCallback(Request $request)
    {
        $accessKey = (string) config('services.momo.access_key');
        $secretKey = (string) config('services.momo.secret_key');
        $providedSignature = (string) $request->input('signature', '');

        $isValidSignature = false;
        if ($accessKey !== '' && $secretKey !== '' && $providedSignature !== '') {
            $rawHash = 'accessKey=' . $accessKey
                . '&amount=' . $request->input('amount', '')
                . '&extraData=' . $request->input('extraData', '')
                . '&message=' . $request->input('message', '')
                . '&orderId=' . $request->input('orderId', '')
                . '&orderInfo=' . $request->input('orderInfo', '')
                . '&orderType=' . $request->input('orderType', '')
                . '&partnerCode=' . $request->input('partnerCode', '')
                . '&payType=' . $request->input('payType', '')
                . '&requestId=' . $request->input('requestId', '')
                . '&responseTime=' . $request->input('responseTime', '')
                . '&resultCode=' . $request->input('resultCode', '')
                . '&transId=' . $request->input('transId', '');

            $computedSignature = hash_hmac('sha256', $rawHash, $secretKey);
            $isValidSignature = hash_equals($computedSignature, $providedSignature);
        }

        $transaction = (string) $request->input('transId', '');
        abort_unless($isValidSignature && (string) $request->input('partnerCode') ===
            (string) config('services.momo.partner_code'), 403);
        $payment = DB::table('momo_payments')
            ->where('order_id', $request->input('orderId'))
            ->where('request_id', $request->input('requestId'))
            ->where('user_id', (int) $this->getUserId())->first();
        abort_unless($payment && (string) $payment->amount === (string) $request->input('amount'), 422);
        $tour = $this->tour->getTourDetail($payment->tour_id);
        abort_if(!$tour, 404);
        if ((string) $request->input('resultCode') !== '0' || $transaction === '') {
            return redirect()->route('tours')->with('error', 'Thanh toán thất bại');
        }
        $updated = DB::table('momo_payments')->where('order_id', $payment->order_id)
            ->whereNull('transaction_id')->update(['transaction_id' => $transaction, 'updated_at' => now()]);
        if (!$updated) {
            $previous = DB::table('momo_payments')->where('order_id', $payment->order_id)->first();
            abort_unless($previous && $previous->transaction_id === $transaction, 409);
            if ($previous->booking_id !== null) {
                return redirect()->route('tours');
            }
        }
        return view('clients.booking', [
            'title' => 'Đã thanh toán', 'tour' => $tour, 'transIdMomo' => $transaction,
            'paidAdults' => $payment->adults, 'paidChildren' => $payment->children,
        ]);
    }

    public function checkBooking(Request $req)
    {
        $tourId = $req->tourId;
        $userId = $this->getUserId();
        $check = $this->booking->checkBooking($tourId, $userId);
        return response()->json(['success' => (bool) $check]);
    }
}
