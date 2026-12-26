<?php

use App\Filament\Pages\Assistant;
use App\Models\AgentProposal;
use App\Models\AgentRun;
use App\Models\Booking;
use App\Models\Movie;
use App\Models\Promo;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Services\Agent\OccupancyService;
use App\Services\Agent\PromoResult;
use App\Services\Agent\PromoResults;
use App\Services\DemoSales;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    // Selasa malam: jadwal Senin dan Selasa siang sudah tayang, sisanya belum
    $this->travelTo(now()->setDate(2026, 12, 29)->setTime(20, 0));
    config(['agent.enabled' => true, 'agent.discount_tiers' => '10:30,20:20,30:10', 'agent.max_discount_percent' => 30]);

    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->buyer = User::factory()->create();
    $this->movie = Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90]);
    $this->small = Studio::create(['name' => 'Studio Kecil', 'capacity' => 20]);
    $this->large = Studio::create(['name' => 'Studio Besar', 'capacity' => 60]);
    $this->run = AgentRun::create(['user_id' => $this->admin->id, 'instruction' => 'Isi jadwal sepi.',
        'date_from' => '2026-12-28', 'date_to' => '2027-01-03', 'max_discount_percent' => 30, 'status' => 'completed']);
    $this->actingAs($this->admin);
});

function resultShow(string $date, ?Studio $studio = null): Showtime
{
    return Showtime::create(['movie_id' => test()->movie->id, 'studio_id' => ($studio ?? test()->small)->id,
        'show_date' => $date, 'start_time' => '12:00:00', 'end_time' => '14:00:00', 'price' => 40000]);
}

/** @param array<int, Showtime> $shows */
function executedProposal(array $shows, float|array $baseline = 10.0, array $values = []): AgentProposal
{
    $promo = Promo::create(['name' => 'Nonton Santai', 'discount_type' => 'percentage', 'discount_value' => 20, 'quota' => 100,
        'start_date' => '2026-12-26 09:00:00', 'end_date' => '2027-01-03 12:00:00', 'targets_showtimes' => true]);
    $proposal = test()->run->proposals()->create($values + [
        'type' => 'promo', 'status' => 'executed', 'reason' => 'Sepi.', 'expires_at' => '2026-12-28 09:00:00',
        'decided_by' => test()->admin->id, 'decided_at' => '2026-12-26 09:00:00',
        'payload' => ['name' => 'Nonton Santai', 'group' => 'B', 'discount_type' => 'percentage', 'discount_value' => 20, 'max_discount' => 32000,
            'quota' => 100, 'code' => null, 'end_date' => '2027-01-03 12:00:00', 'showtime_ids' => collect($shows)->pluck('id')->all()],
        'evidence' => ['showtimes' => collect($shows)->values()->map(fn (Showtime $show, int $i) => [
            'id' => $show->id, 'movie' => 'Film Uji', 'studio' => $show->studio->name, 'starts_at' => "{$show->show_date} 12:00:00",
            'price' => 40000, 'capacity' => $show->studio->capacity, 'sold' => 0, 'occupancy' => 0.0,
            'baseline' => is_array($baseline) ? $baseline[$i] : $baseline, 'history_count' => 16,
        ])->all()],
    ]);
    $proposal->result()->associate($promo)->save();

    return $proposal;
}

function resultSale(Showtime $show, int $seats, array $values = []): Booking
{
    static $n = 0;
    $booking = Booking::forceCreate($values + ['user_id' => test()->buyer->id, 'showtime_id' => $show->id, 'booking_code' => 'CNP-HASIL-'.++$n,
        'subtotal_amount' => 40000 * $seats, 'total_amount' => 40000 * $seats, 'discount_amount' => 0, 'status' => 'paid', 'created_at' => '2026-12-27 10:00:00']);
    foreach (range(1, $seats) as $seat) {
        $booking->tickets()->create(['seat_code' => "A{$seat}", 'ticket_code' => "TKT-HASIL-{$n}-{$seat}"]);
    }

    return $booking;
}

function soleResult(): PromoResult
{
    return app(PromoResults::class)->latest()->sole();
}

test('hanya jadwal yang sudah tayang dibandingkan dengan rata-rata 28 harinya', function () {
    [$played, $upcoming] = [resultShow('2026-12-28'), resultShow('2026-12-31')];
    executedProposal([$played, $upcoming], 10.0);
    resultSale($played, 5);
    resultSale($upcoming, 1);

    $result = soleResult();

    expect($result->played()->pluck('id')->all())->toBe([$played->id])
        ->and($result->occupancy())->toBe(25.0)
        ->and($result->baseline())->toBe(10.0)
        ->and($result->difference())->toBe(15.0)
        ->and($result->sold())->toBe(6);
});

test('rata-rata dihitung per kursi, jadi studio besar berpengaruh lebih besar', function () {
    [$small, $large] = [resultShow('2026-12-28'), resultShow('2026-12-29', $this->large)];
    executedProposal([$small, $large], [20.0, 4.0]);
    resultSale($small, 4);
    resultSale($large, 6);

    // 10 dari 80 kursi, dibanding (20% x 20 + 4% x 60) dari 80 kursi
    expect(soleResult()->occupancy())->toBe(12.5)->and(soleResult()->baseline())->toBe(8.0)->and(soleResult()->difference())->toBe(4.5);
});

test('belum ada perbandingan sebelum jadwalnya tayang', function () {
    executedProposal([$show = resultShow('2026-12-31')]);
    resultSale($show, 3);

    expect(soleResult())->occupancy()->toBeNull()->baseline()->toBeNull()->difference()->toBeNull()->sold()->toBe(3);
    Livewire::test(Assistant::class)->assertSee('Belum ada jadwal yang tayang');
});

test('penurunan ditampilkan apa adanya', function () {
    executedProposal([$show = resultShow('2026-12-28')], 25.0);
    resultSale($show, 1);

    expect(soleResult()->difference())->toBe(-20.0);
    Livewire::test(Assistant::class)->assertSee('turun 20 poin');
});

test('hanya booking lunas yang dihitung, dan penjualan sebelum disetujui dipisahkan', function () {
    executedProposal([$show = resultShow('2026-12-28')]);
    resultSale($show, 2, ['created_at' => '2026-12-26 08:59:59']);
    resultSale($show, 3, ['created_at' => '2026-12-26 09:00:00']);
    resultSale($show, 4, ['status' => 'pending']);
    resultSale($show, 4, ['status' => 'expired']);

    expect(soleResult())->sold()->toBe(5)->soldSinceApproval->toBe(3);
});

test('setiap promo memakai waktu persetujuannya sendiri', function () {
    [$early, $late] = [resultShow('2026-12-28'), resultShow('2026-12-29')];
    executedProposal([$early]);
    executedProposal([$late], values: ['decided_at' => '2026-12-28 09:00:00']);
    resultSale($early, 2);
    resultSale($late, 3);
    resultSale($late, 1, ['created_at' => '2026-12-28 10:00:00']);

    expect(app(PromoResults::class)->latest()->map(fn (PromoResult $result) => [$result->sold(), $result->soldSinceApproval])->all())
        ->toBe([[4, 1], [2, 2]]);
});

test('pemakaian promo dihitung dari transaksi yang benar-benar memakainya', function () {
    $proposal = executedProposal([$show = resultShow('2026-12-28')]);
    $other = Promo::create(['name' => 'Lain', 'discount_type' => 'fixed', 'discount_value' => 1000, 'start_date' => now(), 'end_date' => now()->addDay()]);
    resultSale($show, 2, ['promo_id' => $proposal->result_id, 'discount_amount' => 16000]);
    resultSale($show, 1, ['promo_id' => $proposal->result_id, 'discount_amount' => 8000]);
    resultSale($show, 4, ['promo_id' => $proposal->result_id, 'discount_amount' => 32000, 'status' => 'expired']);
    resultSale($show, 1, ['promo_id' => $other->id, 'discount_amount' => 1000]);
    resultSale($show, 3);

    expect(soleResult())->promoOrders->toBe(2)->promoTickets->toBe(3)->discountGiven->toBe(24000);
    Livewire::test(Assistant::class)->assertSee('2 transaksi, 3 tiket')->assertSee('Rp24.000');
});

test('jadwal yang dibatalkan tidak ikut dibandingkan', function () {
    [$kept, $canceled] = [resultShow('2026-12-28'), resultShow('2026-12-29')];
    executedProposal([$kept, $canceled]);
    $canceled->update(['canceled_at' => now()]);

    expect(soleResult()->unusable)->toBe(1);
});

test('jadwal yang dihapus atau dipindah tidak ikut dibandingkan', function () {
    [$kept, $deleted, $moved] = [resultShow('2026-12-28'), resultShow('2026-12-28', $this->large), resultShow('2026-12-29')];
    executedProposal([$kept, $deleted, $moved]);
    resultSale($kept, 4);
    resultSale($moved, 10);
    $deleted->delete();
    $moved->update(['start_time' => '19:00:00']);

    expect(soleResult())->occupancy()->toBe(20.0)->unusable->toBe(2)->sold()->toBe(4);
    Livewire::test(Assistant::class)->assertSee('2 jadwal tidak dihitung');
});

test('hanya usulan yang menjadi promo yang punya hasil, terbaru lebih dulu', function () {
    $show = resultShow('2026-12-28');
    foreach (['pending', 'rejected', 'failed', 'expired'] as $status) {
        executedProposal([$show], values: ['status' => $status]);
    }
    $ids = collect(range(1, 7))->map(fn (int $i) => executedProposal([$show], values: ['decided_at' => "2026-12-26 1{$i}:00:00"])->id);

    expect(app(PromoResults::class)->latest()->map(fn (PromoResult $result) => $result->proposal->id)->all())
        ->toBe($ids->reverse()->take(5)->values()->all());
});

test('menghitung hasil tidak mengubah promonya dan tetap bisa setelah promonya dihapus', function () {
    $proposal = executedProposal([$show = resultShow('2026-12-28')]);
    resultSale($show, 2);
    DB::table('promos')->where('id', $proposal->result_id)->update(['end_date' => now()->subHour(), 'is_active' => true]);

    soleResult();
    expect((bool) DB::table('promos')->where('id', $proposal->result_id)->value('is_active'))->toBeTrue();

    DB::table('promos')->delete();
    expect(soleResult())->sold()->toBe(2)->promoOrders->toBe(0);
    Livewire::test(Assistant::class)->assertSee('Hasil promo');
});

test('jumlah kueri tidak bertambah bersama jumlah promo', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(PromoResults::class)->latest();

        return count(DB::getQueryLog());
    };
    executedProposal([resultShow('2026-12-28')]);
    $one = $count();
    executedProposal([resultShow('2026-12-29'), resultShow('2026-12-30')]);
    executedProposal([resultShow('2026-12-31')]);

    expect($count())->toBe($one);
});

test('halaman menampilkan perbandingannya tanpa menyatakan promonya sebagai penyebab', function () {
    executedProposal([$played = resultShow('2026-12-28'), resultShow('2026-12-31')], 10.0);
    resultSale($played, 5);

    Livewire::test(Assistant::class)
        ->assertSeeInOrder(['Hasil promo', 'Nonton Santai', '1 dari 2 jadwal sudah tayang', '25%', '10%', 'naik 15 poin'])
        ->assertSee('bukan bukti')
        ->assertDontSee('Simulasi');
});

test('data demo ditandai sebagai simulasi', function () {
    executedProposal([resultShow('2026-12-28')]);
    $this->mock(DemoSales::class)->shouldReceive('isDemoDatabase')->andReturnTrue();

    Livewire::test(Assistant::class)->assertSee('Simulasi')->assertSee('penjualan fiktif');
});

test('bagian hasil tidak tampil sebelum ada promo yang disetujui', function () {
    executedProposal([resultShow('2026-12-31')], values: ['status' => 'rejected']);

    Livewire::test(Assistant::class)->assertDontSee('Hasil promo');
});

test('kesalahan saat menghitung hasil tidak merusak halaman', function () {
    executedProposal([resultShow('2026-12-28')]);
    $this->mock(OccupancyService::class)->shouldReceive('soldTickets')->andThrow(new RuntimeException('gagal'));

    Livewire::test(Assistant::class)->assertOk()->assertSee('Keputusan terakhir')->assertSee('Hasilnya tidak bisa dihitung');
});
