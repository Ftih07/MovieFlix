<?php

use App\Filament\Resources\Promos\Pages\CreatePromo;
use App\Filament\Resources\Promos\Pages\ListPromos;
use App\Models\Movie;
use App\Models\Promo;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Services\PromoService;
use Illuminate\Database\UniqueConstraintViolationException;
use Livewire\Livewire;

beforeEach(function () {
    // Jumat
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    $this->customer = User::factory()->create();
});

function promo(array $values = [], array $rules = []): Promo
{
    $promo = Promo::create($values + [
        'name' => 'Promo Uji',
        'discount_type' => 'percentage',
        'discount_value' => 20,
        'start_date' => now()->subDay(),
        'end_date' => now()->addWeek(),
    ]);
    foreach ($rules as $type => $value) {
        $promo->rules()->create(['rule_type' => $type, 'rule_value' => $value]);
    }

    return $promo;
}

/** Promo yang hanya berlaku di jadwal ini. */
function targetedPromo(array $showtimes, array $values = []): Promo
{
    $promo = promo($values + ['targets_showtimes' => true]);
    $promo->showtimes()->attach(collect($showtimes)->pluck('id'));

    return $promo;
}

function promoShow(): Showtime
{
    return Showtime::create([
        'movie_id' => Movie::firstOrCreate(['slug' => 'film-uji'], ['title' => 'Film Uji', 'duration' => 90])->id,
        'studio_id' => Studio::firstOrCreate(['name' => 'Studio Uji'], ['capacity' => 20])->id,
        'show_date' => now()->addDays(3)->toDateString(),
        'start_time' => '12:00:00',
        'end_time' => '14:00:00',
        'price' => 50000,
    ]);
}

/** Harga untuk 2 tiket seharga Rp100.000. */
function price(?string $code = null, ?Showtime $showtime = null, int $subtotal = 100000, int $tickets = 2, bool $points = false): array
{
    return app(PromoService::class)->calculate($subtotal, $tickets, $code, $points, test()->customer, $showtime);
}

// Perilaku yang harus tetap sama untuk promo yang sudah ada

test('promo untuk semua jadwal menghasilkan harga yang sama seperti sebelumnya', function (array $values, array $rules, int $discount) {
    $promo = promo($values, $rules);

    expect(price())->toMatchArray([
        'promo_id' => $discount > 0 ? $promo->id : null,
        'subtotal' => 100000,
        'total_amount' => 100000 - $discount,
    ])->and((int) price()['discount_amount'])->toBe($discount)
        // Jadwal mana pun tidak mengubah hasilnya
        ->and(price(showtime: promoShow()))->toEqual(price());
})->with([
    'persentase' => [[], [], 20000],
    'persentase dengan batas' => [['max_discount' => 15000], [], 15000],
    'nominal' => [['discount_type' => 'fixed', 'discount_value' => 12000], [], 12000],
    'minimal belanja terpenuhi' => [[], ['min_purchase_amount' => '100000'], 20000],
    'minimal belanja kurang' => [[], ['min_purchase_amount' => '100001'], 0],
    'minimal tiket terpenuhi' => [[], ['min_ticket_qty' => '2'], 20000],
    'minimal tiket kurang' => [[], ['min_ticket_qty' => '3'], 0],
    'hari ini' => [[], ['specific_day' => 'friday'], 20000],
    'hari lain' => [[], ['specific_day' => 'Tuesday'], 0],
    'dua syarat, satu gagal' => [[], ['min_ticket_qty' => '2', 'specific_day' => 'Tuesday'], 0],
    'belum mulai' => [['start_date' => '2026-12-26 00:00:00'], [], 0],
    'sudah berakhir' => [['end_date' => '2026-12-25 11:59:00'], [], 0],
    'kuota habis' => [['quota' => 0], [], 0],
]);

test('kode promo dan promo otomatis dipilih yang diskonnya terbesar', function () {
    $code = promo(['code' => 'KODE', 'discount_value' => 10]);
    $auto = promo(['discount_value' => 5]);

    expect(price('KODE')['promo_id'])->toBe($code->id);

    $auto->update(['discount_value' => 30]);

    expect(price('KODE')['promo_id'])->toBe($auto->id)
        ->and(price('SALAH'))->toBe(['error' => 'Promo tidak valid atau sudah expired.']);
});

test('poin dipakai setelah diskon', function () {
    promo();
    $this->customer->forceFill(['point_balance' => 30])->save();

    expect(price(points: true))->toMatchArray(['points_used' => 30, 'total_amount' => 50000]);
});

// Promo bertarget jadwal

test('promo bertarget hanya berlaku di jadwal targetnya', function () {
    [$first, $second, $other] = [promoShow(), promoShow(), promoShow()];
    $promo = targetedPromo([$first, $second]);

    expect(price(showtime: $first)['promo_id'])->toBe($promo->id)
        ->and((int) price(showtime: $second)['total_amount'])->toBe(80000)
        ->and(price(showtime: $other)['promo_id'])->toBeNull()
        ->and((int) price(showtime: $other)['total_amount'])->toBe(100000)
        // Pemanggil yang lupa mengirim jadwal tidak boleh mendapat diskon
        ->and(price()['promo_id'])->toBeNull();
});

test('kode promo bertarget ditolak di jadwal lain', function () {
    [$target, $other] = [promoShow(), promoShow()];
    $promo = targetedPromo([$target], ['code' => 'SEPI']);

    expect(price('SEPI', $target)['promo_id'])->toBe($promo->id)
        ->and(price('SEPI', $other))->toHaveKey('error');
});

test('promo tidak menjadi berlaku untuk semua jadwal setelah targetnya dihapus', function () {
    [$target, $other] = [promoShow(), promoShow()];
    $promo = targetedPromo([$target]);

    $target->delete();

    expect($promo->showtimes()->count())->toBe(0)
        ->and(price(showtime: $other)['promo_id'])->toBeNull();
});

test('menyunting promo tidak menghilangkan targetnya', function () {
    $target = promoShow();
    $promo = targetedPromo([$target]);

    Promo::find($promo->id)->update(['name' => 'Nama Baru', 'quota' => 5]);

    expect($promo->fresh()->targets_showtimes)->toBeTrue()
        ->and(price(showtime: $target)['promo_id'])->toBe($promo->id)
        ->and(price(showtime: promoShow())['promo_id'])->toBeNull();
});

test('satu jadwal hanya tercatat sekali di promo yang sama', function () {
    $target = promoShow();
    $promo = targetedPromo([$target]);

    expect(fn () => $promo->showtimes()->attach($target->id))->toThrow(UniqueConstraintViolationException::class);
});

test('promo dengan syarat yang belum didukung tidak berlaku', function (string $type) {
    promo([], [$type => '1']);

    expect(price(showtime: promoShow())['promo_id'])->toBeNull();
})->with(['specific_movie_id', 'new_user_only']);

test('daftar promo di admin menunjukkan cakupan jadwalnya', function () {
    promo(['name' => 'Promo Umum']);
    targetedPromo([promoShow(), promoShow()], ['name' => 'Promo Sepi']);

    Livewire::test(ListPromos::class)
        ->assertSee('Semua jadwal')
        ->assertSee('2 jadwal tertentu');
});

// S-16

test('diskon tidak pernah melebihi harga dan tidak pernah negatif', function (array $values, int $discount) {
    $this->customer->forceFill(['point_balance' => 30])->save();
    promo($values);

    $price = price(points: true);
    $paid = 100000 - $discount;

    expect($price['discount_amount'])->toEqual($discount)
        ->and($price['points_used'])->toEqual(min(30, $paid / 1000))
        ->and($price['total_amount'])->toEqual(max(0, $paid - 30000));
})->with([
    'nominal melebihi harga' => [['discount_type' => 'fixed', 'discount_value' => 160000], 100000],
    'persentase di atas 100' => [['discount_value' => 150], 100000],
    'nominal negatif' => [['discount_type' => 'fixed', 'discount_value' => -5000], 0],
    'persentase negatif' => [['discount_value' => -10], 0],
]);

test('formulir promo menolak diskon di luar batas', function (array $values, array $errors) {
    $this->actingAs(User::factory()->create(['role' => 'admin']));

    Livewire::test(CreatePromo::class)
        ->fillForm($values + [
            'name' => 'Promo Formulir', 'discount_type' => 'percentage', 'discount_value' => 10,
            'start_date' => now(), 'end_date' => now()->addDay(),
        ])
        ->call('create')
        ->assertHasFormErrors($errors);

    expect(Promo::count())->toBe(0);
})->with([
    'persentase di atas 100' => [['discount_value' => 101], ['discount_value']],
    'persentase nol' => [['discount_value' => 0], ['discount_value']],
    'nominal negatif' => [['discount_type' => 'fixed', 'discount_value' => -1], ['discount_value']],
    'batas diskon nol' => [['max_discount' => 0], ['max_discount']],
    'kuota negatif' => [['quota' => -1], ['quota']],
]);

test('formulir promo tetap menerima nominal di atas 100 dan persentase tepat 100', function (array $values) {
    $this->actingAs(User::factory()->create(['role' => 'admin']));

    Livewire::test(CreatePromo::class)
        ->fillForm($values + ['name' => 'Promo Formulir', 'start_date' => now(), 'end_date' => now()->addDay()])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Promo::count())->toBe(1);
})->with([
    'nominal' => [['discount_type' => 'fixed', 'discount_value' => 15000]],
    'persentase' => [['discount_type' => 'percentage', 'discount_value' => 100, 'max_discount' => 25000, 'quota' => 5]],
]);
