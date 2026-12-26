<?php

use App\Filament\Pages\ScanTicket;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

test('halaman pindai memuat pustaka pemindai dari situs ini sendiri', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));

    Livewire::test(ScanTicket::class)
        ->assertDontSeeHtml('unpkg.com')
        ->assertSeeHtml('src="'.asset('js/html5-qrcode-2.3.9.min.js').'"');

    // Isinya harus persis berkas dari paket npm versi itu
    expect(hash_file('sha256', public_path('js/html5-qrcode-2.3.9.min.js')))->toBe('d7c61ee19e11825c732253fdddd109c20867effd5bf707d1ebc521f0136aa810');
});

test('halaman error tidak memuat skrip dari luar', function (int $code, string $message) {
    Route::get('/uji-error', fn () => abort($code));

    $html = $this->get('/uji-error')->assertStatus($code)->assertSee($message)->getContent();

    expect($html)->not->toMatch('/<(script|link)[^>]+(src|href)="https?:/');
})->with([
    [403, 'Akses Ditolak'],
    [404, 'Film Tidak Ditemukan'],
    [500, 'Proyektor Bermasalah'],
    [503, 'Bioskop Sedang Renovasi'],
]);
