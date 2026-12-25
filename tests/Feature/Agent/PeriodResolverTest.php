<?php

use App\Services\Agent\PeriodResolver;
use Illuminate\Support\Carbon;

/** Tanggal awal dan akhir periode bila sekarang pukul sekian (WIB). */
function periodAt(string $now, string $choice, ?string $from = null, ?string $to = null): array
{
    Carbon::setTestNow(Carbon::parse($now, 'Asia/Jakarta'));
    $period = (new PeriodResolver)->resolve($choice, $from, $to);

    return [$period->from->toDateString(), $period->to->toDateString()];
}

test('minggu depan selalu Senin sampai Minggu berikutnya', function (string $now, string $from, string $to) {
    expect(periodAt($now, PeriodResolver::NEXT_WEEK))->toBe([$from, $to]);
})->with([
    'Senin' => ['2026-12-21 00:00', '2026-12-28', '2027-01-03'],
    'Selasa' => ['2026-12-22 09:00', '2026-12-28', '2027-01-03'],
    'Rabu' => ['2026-12-23 09:00', '2026-12-28', '2027-01-03'],
    'Kamis' => ['2026-12-24 09:00', '2026-12-28', '2027-01-03'],
    'Jumat, melewati tahun baru' => ['2026-12-25 12:00', '2026-12-28', '2027-01-03'],
    'Sabtu' => ['2026-12-26 09:00', '2026-12-28', '2027-01-03'],
    'Minggu malam' => ['2026-12-27 23:59', '2026-12-28', '2027-01-03'],
    // Di UTC masih hari Minggu
    'Senin dini hari WIB' => ['2026-12-28 01:00', '2027-01-04', '2027-01-10'],
    'Kamis malam tahun baru' => ['2026-12-31 23:59', '2027-01-04', '2027-01-10'],
]);

test('7 hari ke depan dimulai besok', function () {
    expect(periodAt('2026-12-28 23:30', PeriodResolver::NEXT_7_DAYS))->toBe(['2026-12-29', '2027-01-04']);
});

test('rentang khusus dipakai apa adanya', function (string $from, string $to) {
    expect(periodAt('2026-12-25 12:00', PeriodResolver::CUSTOM, $from, $to))->toBe([$from, $to]);
})->with([
    'hari ini saja' => ['2026-12-25', '2026-12-25'],
    'tepat 14 hari' => ['2026-12-26', '2027-01-08'],
]);

test('rentang khusus yang tidak masuk akal ditolak', function (?string $from, ?string $to) {
    expect(fn () => periodAt('2026-12-25 12:00', PeriodResolver::CUSTOM, $from, $to))->toThrow(InvalidArgumentException::class);
})->with([
    '15 hari' => ['2026-12-26', '2027-01-09'],
    'terbalik' => ['2026-12-28', '2026-12-27'],
    'sudah lewat' => ['2026-12-24', '2026-12-28'],
    'tanpa awal' => [null, '2026-12-28'],
    'tanpa akhir' => ['2026-12-28', null],
    'bukan tanggal' => ['besok', '2026-12-28'],
    'tanggal tidak ada' => ['2027-01-01', '2027-02-30'],
]);

test('pilihan periode yang tidak dikenal ditolak', function () {
    expect(fn () => periodAt('2026-12-25 12:00', 'bulan_depan'))->toThrow(InvalidArgumentException::class);
});
