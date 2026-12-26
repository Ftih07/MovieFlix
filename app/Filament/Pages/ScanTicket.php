<?php

namespace App\Filament\Pages;

use App\Models\Booking;
use App\Models\BookingProduct;
use App\Models\Showtime;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

/** Petugas memindai QR tiket di pintu masuk, lalu menyerahkan snack yang sudah dipesan. */
class ScanTicket extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-qr-code';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.scan-ticket';

    public ?array $scanResult = null;

    public ?string $scanStatus = null;

    public ?array $snackItems = null;

    /** Booking yang snacknya boleh diserahkan; kosong bila tiketnya ditolak karena belum lunas atau beda hari. */
    #[Locked]
    public ?int $snackBookingId = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'admin';
    }

    /** Panel hanya memeriksa akses saat halaman dibuka; ini berlaku untuk setiap permintaan sesudahnya. */
    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function processScan(string $bookingCode): void
    {
        $this->reset('scanResult', 'scanStatus', 'snackItems', 'snackBookingId');

        $booking = Booking::with(['tickets', 'showtime.movie', 'showtime.studio', 'user'])
            ->where('booking_code', trim($bookingCode))
            ->first();

        if (! $booking) {
            $this->refuse('Tiket Tidak Ditemukan!');

            return;
        }

        if ($booking->status !== 'paid') {
            $this->refuse($booking->status === 'pending' ? 'Tiket Belum Lunas!' : 'Tiket Tidak Berlaku!');

            return;
        }

        $showtime = $booking->showtime;
        $startsAt = $this->startsAt($showtime);
        $details = [
            'movie' => $showtime->movie->title,
            'show' => $startsAt->locale('id')->isoFormat('dddd, D MMMM YYYY [pukul] HH.mm'),
            'studio' => $showtime->studio->name,
            'seats' => $booking->tickets->pluck('seat_code')->join(', '),
            'user' => $booking->user->name ?? 'Penonton',
        ];

        if (! $this->isShowDay($showtime, $startsAt)) {
            $this->refuse($startsAt->isFuture() ? 'Belum Hari Tayangnya!' : 'Jadwalnya Sudah Lewat!', $details);

            return;
        }

        $this->snackBookingId = $booking->id;
        $this->loadSnacks();

        // Satu kueri bersyarat, supaya dua petugas yang memindai bersamaan tidak sama-sama diterima
        if ($booking->tickets()->where('status', 'valid')->update(['status' => 'used']) === 0) {
            $this->refuse('Tiket Sudah Digunakan!', $details);

            return;
        }

        $this->scanStatus = 'success';
        $this->scanResult = ['message' => 'Akses Diberikan!', ...$details];
        Notification::make()->success()->title('Akses Diberikan!')->send();
    }

    public function claimSingleSnack(int $bookingProductId): void
    {
        $item = BookingProduct::with('product')
            ->where('booking_id', $this->snackBookingId)
            ->where('status', 'unclaimed')
            ->find($bookingProductId);

        if ($item) {
            $item->update(['status' => 'claimed']);
            Notification::make()->success()->title("{$item->product->name} sudah diserahkan.")->send();
        }

        $this->loadSnacks();
    }

    /** @param  array<string, string>  $details */
    private function refuse(string $message, array $details = []): void
    {
        $this->scanStatus = 'error';
        $this->scanResult = ['message' => $message, ...$details];
        Notification::make()->danger()->title($message)->send();
    }

    private function loadSnacks(): void
    {
        $this->snackItems = $this->snackBookingId === null ? null : BookingProduct::with('product')
            ->where('booking_id', $this->snackBookingId)
            ->orderBy('id')
            ->get()
            ->map(fn (BookingProduct $item) => [
                'id' => $item->id,
                'name' => $item->product->name,
                'quantity' => $item->quantity,
                'claimed' => $item->status === 'claimed',
            ])
            ->all();
    }

    private function startsAt(Showtime $showtime): CarbonImmutable
    {
        return CarbonImmutable::parse(substr($showtime->show_date, 0, 10).' '.$showtime->start_time);
    }

    /** Diterima sepanjang hari tayangnya; jadwal yang lewat tengah malam diterima sampai filmnya selesai. */
    private function isShowDay(Showtime $showtime, CarbonImmutable $startsAt): bool
    {
        if ($startsAt->isToday()) {
            return true;
        }

        $endsAt = $startsAt->setTimeFromTimeString($showtime->end_time);

        return $endsAt->lessThanOrEqualTo($startsAt) && now()->betweenExcluded($startsAt, $endsAt->addDay());
    }
}
