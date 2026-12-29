<?php

namespace App\Http\Controllers\clients;

use App\Http\Controllers\Controller;
use App\Models\clients\Booking;
use App\Models\clients\Tours;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TourBookedController extends Controller
{
    private $tour;
    private $booking;

    public function __construct()
    {
        parent::__construct();
        $this->tour = new Tours();
        $this->booking = new Booking();
    }

    public function index(Request $req)
    {
        $title = 'Tour đã đặt';
        $userId = (int) $this->getUserId();
        $bookingId = (int) $req->input('bookingId');
        $checkoutId = (int) $req->input('checkoutId');

        $tour_booked = $this->tour->tourBooked($bookingId, $checkoutId);
        if ($tour_booked && (int) $tour_booked->userId !== $userId) {
            abort(403, 'Bạn không có quyền xem đơn đặt tour này.');
        }

        $hide = 'hide';
        if ($tour_booked && $tour_booked->startDate) {
            $today = Carbon::now();
            $startDate = Carbon::parse($tour_booked->startDate);
            $diffInDays = $today->diffInDays($startDate, false);
            $hide = $diffInDays >= 7 ? '' : 'hide';

            if ($this->booking->checkCancelBooking($bookingId, $userId) === false) {
                $hide = 'hide';
            }
        }

        return view('clients.tour-booked', compact('title', 'tour_booked', 'hide', 'bookingId'));
    }

    public function cancelBooking(Request $req)
    {
        $userId = (int) $this->getUserId();
        $bookingId = (int) $req->input('bookingId');

        if ($userId <= 0 || $bookingId <= 0) {
            toastr()->error('Yêu cầu hủy tour không hợp lệ!', [], 'Thông báo');
            return redirect()->route('home');
        }

        $cancelled = DB::transaction(function () use ($bookingId, $userId) {
            $booking = DB::table('tbl_booking')
                ->where('bookingId', $bookingId)
                ->where('userId', $userId)
                ->lockForUpdate()
                ->first();

            if (!$booking || in_array($booking->bookingStatus, ['c', 'f'], true)) {
                return false;
            }

            $updated = DB::table('tbl_booking')
                ->where('bookingId', $bookingId)
                ->where('userId', $userId)
                ->whereNotIn('bookingStatus', ['c', 'f'])
                ->update(['bookingStatus' => 'c']);

            if ($updated !== 1) {
                return false;
            }

            $restoreSeats = max(0, (int) $booking->numAdults + (int) $booking->numChildren);
            if ($restoreSeats > 0) {
                DB::table('tbl_tours')
                    ->where('tourId', $booking->tourId)
                    ->increment('quantity', $restoreSeats);
            }

            return true;
        });

        if ($cancelled) {
            toastr()->success('Hủy thành công!', [], 'Thông báo');
        } else {
            toastr()->error('Không thể hủy đơn đặt tour này!', [], 'Thông báo');
        }

        return redirect()->route('home');
    }
}
