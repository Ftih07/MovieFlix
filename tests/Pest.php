<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)
    ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    // Permintaan HTTP yang tidak dipalsukan menggagalkan test, bukan sampai ke layanan sungguhan
    ->beforeEach(fn () => Illuminate\Support\Facades\Http::preventStrayRequests())
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Mengisi data demo. Seeder hanya dijalankan sekali per proses karena lambat; test berikutnya
 * menyalin barisnya. Berkas gambar hanya ada bila $fresh. Waktunya harus sama di semua test yang memakainya.
 */
function seedDemo(bool $fresh = false): void
{
    static $rows = null;

    if ($fresh || $rows === null) {
        test()->seed(Database\Seeders\DemoSeeder::class);
        $rows = collect(Illuminate\Support\Facades\Schema::getTableListing(schemaQualified: false))
            ->reject(fn (string $table) => $table === 'migrations')
            ->mapWithKeys(fn (string $table) => [$table => Illuminate\Support\Facades\DB::table($table)->get()->map(fn ($row) => (array) $row)])
            ->all();

        return;
    }

    // Urutan tabel tidak mengikuti relasinya, dan transaksi test tidak pernah di-commit
    Illuminate\Support\Facades\DB::statement('PRAGMA defer_foreign_keys = ON');
    foreach ($rows as $table => $records) {
        $records->chunk(500)->each(fn ($chunk) => Illuminate\Support\Facades\DB::table($table)->insert($chunk->values()->all()));
    }
}
