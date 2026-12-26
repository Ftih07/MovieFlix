<?php

use App\Filament\Pages\Assistant;
use App\Models\AgentRun;
use App\Models\Movie;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Services\Agent\AgentContext;
use App\Services\Agent\AgentRunner;
use App\Services\Agent\InstructionFilter;
use App\Services\Agent\LlmClient;
use App\Services\Agent\LlmException;
use App\Services\Agent\LlmResponse;
use App\Services\Agent\ShowtimeFilter;
use App\Services\Agent\ToolRegistry;
use Illuminate\Support\Sleep;
use Livewire\Livewire;
use Tests\Support\FakeLlmClient;

beforeEach(function () {
    // Jumat; "minggu depan" adalah 28 Des - 3 Jan
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    config(['agent.enabled' => true, 'agent.discount_tiers' => '10:30,20:20,30:10', 'agent.max_discount_percent' => 30]);
    $this->actingAs($this->admin = User::factory()->create(['role' => 'admin']));

    foreach (['Galaksi Ketujuh', 'Kurir Terakhir', 'Robo dan Rara'] as $title) {
        Movie::create(['title' => $title, 'slug' => str($title)->slug(), 'duration' => 90]);
    }
    foreach (['Studio 1', 'Studio 2', 'Studio 3 Premiere'] as $name) {
        Studio::create(['name' => $name, 'capacity' => 20]);
    }
});

/** Setiap studio memutar satu film per hari pada jam 12 tanpa penonton, jadi semuanya kelompok A. */
function filterShows(): void
{
    $movies = Movie::orderBy('id')->pluck('id');
    foreach (Studio::orderBy('id')->pluck('id') as $i => $studio) {
        foreach (range(-14, 9) as $day) {
            Showtime::create([
                'movie_id' => $movies[($i + $day + 15) % 3], 'studio_id' => $studio, 'show_date' => now()->addDays($day)->toDateString(),
                'start_time' => '12:00:00', 'end_time' => '14:00:00', 'price' => 40000,
            ]);
        }
    }
}

/** @param array<int, LlmResponse|Throwable> $answers */
function filteredRun(string $instruction, array $answers, bool $propose = true, array $checkAnswers = []): AgentRun
{
    filterShows();
    $run = AgentRun::create(['user_id' => test()->admin->id, 'instruction' => $instruction,
        'date_from' => '2026-12-28', 'date_to' => '2027-01-03', 'max_discount_percent' => 30]);
    test()->llm = new FakeLlmClient(
        FakeLlmClient::toolCall('set_plan', ['steps' => ['Baca data', 'Usulkan promo']]),
        FakeLlmClient::toolCalls(['get_showtime_occupancy'], ['get_active_promos']),
        ...[...($propose ? [FakeLlmClient::toolCall('propose_promo', ['group' => 'A', 'name' => 'Nonton Santai', 'reason' => 'Sepi.'])] : []), FakeLlmClient::text('Selesai.')],
    );
    test()->llm->filterAnswers = $answers;
    test()->llm->checkAnswers = $checkAnswers;
    app()->instance(LlmClient::class, test()->llm);
    app(AgentRunner::class)->run($run);

    return $run->fresh();
}

function readFilter(string $instruction, array $fields): ShowtimeFilter|string
{
    return InstructionFilter::fromDatabase($instruction)->read(FakeLlmClient::filter($fields));
}

/** @return array<int, Showtime> Jadwal target di semua usulan run ini */
function proposedShows(AgentRun $run): array
{
    return Showtime::with(['movie', 'studio'])->findMany($run->proposals->flatMap(fn ($proposal) => $proposal->payload['showtime_ids']))->all();
}

test('usulan hanya berisi jadwal yang sesuai batasan di instruksi', function (string $instruction, array $fields, Closure $matches, int $count) {
    $run = filteredRun($instruction, [FakeLlmClient::filter($fields)]);
    $shows = proposedShows($run);

    expect($run->status)->toBe('completed')
        ->and($shows)->toHaveCount($count)
        ->and(array_filter($shows, fn (Showtime $show) => ! $matches($show)))->toBe([])
        // Jadwal di luar batasan bukan jadwal yang terlewat
        ->and($run->coverage['missed'])->toBe([])
        ->and($run->coverage['proposed'])->toHaveCount($count);
})->with([
    'satu film' => ['Isi jadwal sepi, hanya film Galaksi Ketujuh', ['only_movies' => ['Galaksi Ketujuh']],
        fn ($show) => $show->movie->title === 'Galaksi Ketujuh', 7],
    'satu studio' => ['Isi jadwal sepi di studio 2 saja', ['only_studios' => ['studio 2']],
        fn ($show) => $show->studio->name === 'Studio 2', 7],
    'akhir pekan berarti Jumat sampai Minggu' => ['Isi jadwal sepi akhir pekan', ['only_days' => ['akhir_pekan']],
        fn ($show) => $show->show_date >= '2027-01-01', 9],
    'hari tertentu' => ['Buat promo untuk Senin dan Selasa', ['only_days' => ['senin', 'selasa']],
        fn ($show) => $show->show_date <= '2026-12-29', 6],
    'kecuali studio' => ['Isi jadwal sepi kecuali Studio 1', ['except_studios' => ['Studio 1']],
        fn ($show) => $show->studio->name !== 'Studio 1', 14],
    'gabungan' => ['Promo film Kurir Terakhir di hari kerja', ['only_movies' => ['Kurir Terakhir'], 'only_days' => ['hari_kerja']],
        fn ($show) => $show->movie->title === 'Kurir Terakhir' && $show->show_date <= '2026-12-31', 4],
    'tanpa batasan' => ['Isi jadwal sepi minggu depan', [], fn () => true, 21],
]);

test('batasan tercatat sebagai langkah dan disampaikan ke LLM', function () {
    $run = filteredRun('Isi jadwal sepi film Galaksi Ketujuh di akhir pekan', [FakeLlmClient::filter(['only_movies' => ['Galaksi Ketujuh'], 'only_days' => ['akhir_pekan']])]);
    $text = 'hanya film Galaksi Ketujuh; hanya akhir pekan (Jumat-Minggu)';

    expect($run->steps->pluck('sequence')->all())->toBe([1, 2, 3, 4, 5])
        ->and($run->steps[0]->tool)->toBe('set_filter')
        ->and($run->showtimeFilter()->describe())->toBe($text)
        ->and($this->llm->requests[0]['messages'][0]['content'])->toContain($text)
        // Kalimat ini pernah disalin LLM ke ringkasan untuk admin, jadi tidak boleh menyebut nama tool
        ->and(collect(explode("\n", $this->llm->requests[0]['messages'][0]['content']))->first(fn (string $line) => str_starts_with($line, 'Batasan dari')))->not->toContain('get_')
        ->and(json_encode($this->llm->requests[2]['messages'], JSON_UNESCAPED_UNICODE))->toContain('filter')
        ->and($this->llm->filters)->toHaveCount(1);
});

test('run tanpa batasan tidak punya langkah tambahan', function () {
    $run = filteredRun('Isi jadwal sepi minggu depan', []);

    expect($run->steps[0]->tool)->toBe('set_plan')->and($run->showtimeFilter()->isEmpty())->toBeTrue();
});

test('nama dicocokkan ke data walaupun tidak ditulis persis', function (string $instruction, array $fields, array $only) {
    expect(readFilter($instruction, $fields)->only)->toBe($only);
})->with([
    'sebagian judul' => ['promo film galaksi', ['only_movies' => ['galaksi']], ['movies' => ['Galaksi Ketujuh']]],
    'salah ketik' => ['promo film galaksi ketuju', ['only_movies' => ['galaksi ketuju']], ['movies' => ['Galaksi Ketujuh']]],
    'nama studio pendek' => ['isi studio 3', ['only_studios' => ['studio 3']], ['studios' => ['Studio 3 Premiere']]],
    'angka saja' => ['isi studio 1 dan 2', ['only_studios' => ['studio 1', '2']], ['studios' => ['Studio 1', 'Studio 2']]],
    'angka dalam huruf' => ['isi studio dua', ['only_studios' => ['Studio 2']], ['studios' => ['Studio 2']]],
    'huruf besar di hari' => ['isi hari Sabtu', ['only_days' => ['Sabtu']], ['days' => ['sabtu']]],
    'kata pembeda saja' => ['isi studio premiere', ['only_studios' => ['Studio Premiere']], ['studios' => ['Studio 3 Premiere']]],
    'film ditulis di kolom studio' => ['promo Kurir Terakhir', ['only_studios' => ['Kurir Terakhir']], ['movies' => ['Kurir Terakhir']]],
    'keterangan, bukan nama studio' => ['Studio sering kosong, bantu dong', ['only_studios' => ['Studio sering kosong']], []],
    'minggu depan ditulis sebagai hari' => ['promo Kurir Terakhir minggu depan', ['only_movies' => ['Kurir Terakhir'], 'only_days' => ['minggu', 'minggu_depan']], ['movies' => ['Kurir Terakhir']]],
    'semua berarti tanpa batasan' => ['isi semua studio', ['only_studios' => ['semua studio']], []],
]);

test('nama yang tidak ada di data tidak diganti dengan semua jadwal', function () {
    $run = filteredRun('Isi jadwal sepi film Avatar', [FakeLlmClient::filter(['only_movies' => ['Avatar']])], propose: false);

    expect($run->status)->toBe('completed')
        ->and($run->proposals)->toBeEmpty()
        ->and($run->coverage['missed'])->toBe([])
        ->and($run->showtimeFilter()->unmatched)->toBe(['Avatar'])
        ->and($run->steps->firstWhere('tool', 'get_showtime_occupancy')->result['note'])->toContain('batasan');
    Livewire::test(Assistant::class)->assertSee('Tidak ditemukan')->assertSee('Avatar');
});

test('cakupan tidak menyebut batasan lain bila filmnya tidak ditemukan', function () {
    $filter = readFilter('Isi film Avatar di akhir pekan', ['only_movies' => ['Avatar'], 'only_days' => ['akhir_pekan']]);

    expect((new Assistant)->scopeText($filter))->toBe('Tidak ada jadwal yang cocok');
});

test('nomor studio yang berbeda tidak dianggap salah ketik', function () {
    $filter = readFilter('isi studio 4', ['only_studios' => ['studio 4']]);

    expect($filter->only)->toBe(['studios' => []])->and($filter->unmatched)->toBe(['studio 4']);
});

test('beberapa studio dibaca sama walaupun urutannya berbeda', function (array $studios) {
    $filter = readFilter('isi studio 5, studio 1 dan studio 2', ['only_studios' => $studios]);

    expect($filter)->toBeInstanceOf(ShowtimeFilter::class)
        ->and(collect($filter->only['studios'])->sort()->values()->all())->toBe(['Studio 1', 'Studio 2'])
        ->and($filter->unmatched)->toBe(['studio 5']);
})->with([
    [['studio 5', 'studio 1', 'studio 2']],
    [['studio 1', 'studio 2', 'studio 5']],
    [[' studio 2 ', ' studio 1 ', ' studio 5 ']],
]);

test('kata film tidak ikut tampil sebagai nama yang tidak ditemukan', function () {
    expect(readFilter('isi jadwal sepi film Avatar', ['only_movies' => ['film Avatar']])->unmatched)->toBe(['Avatar']);
});

test('batasan yang tidak sesuai instruksi ditolak', function (string $instruction, array $fields) {
    expect(readFilter($instruction, $fields))->toBeString()->not->toBe('');
})->with([
    'film karangan AI' => ['Isi jadwal sepi minggu depan', ['only_movies' => ['Galaksi Ketujuh']]],
    'hari karangan AI' => ['Isi jadwal sepi minggu depan', ['only_days' => ['akhir_pekan']]],
    'film terlewat' => ['Isi jadwal sepi Galaksi Ketujuh', []],
    'studio terlewat' => ['Isi jadwal sepi studio 2', []],
    'hari terlewat' => ['Isi jadwal sepi hari Sabtu', []],
    'hari yang salah' => ['Isi jadwal sepi hari Sabtu', ['only_days' => ['senin']]],
    'salah satu film terlewat' => ['Galaksi Ketujuh dan Kurir Terakhir', ['only_movies' => ['Galaksi Ketujuh']]],
    'hanya dan kecuali sekaligus' => ['Isi studio 2', ['only_studios' => ['studio 2'], 'except_studios' => ['studio 2']]],
    'hari tidak dikenal' => ['Isi hari Sabtu', ['only_days' => ['besok']]],
    'bukan daftar teks' => ['Isi studio 2', ['only_studios' => [['studio 2']]]],
]);

test('minggu depan bukan hari Minggu', function (string $instruction, array $fields, bool $valid) {
    expect(readFilter($instruction, $fields) instanceof ShowtimeFilter)->toBe($valid);
})->with([
    ['Isi jadwal sepi minggu depan', [], true],
    ['Isi jadwal sepi minggu ini', [], true],
    ['Isi jadwal sepi hari Minggu', [], false],
    ['Isi jadwal sepi hari Minggu', ['only_days' => ['minggu']], true],
]);

test('jawaban yang melewatkan nama ditanyakan sekali lagi dengan penjelasan', function () {
    $run = filteredRun('Isi jadwal sepi studio 2', [FakeLlmClient::filter(), FakeLlmClient::filter(['only_studios' => ['studio 2']])]);

    expect($this->llm->filters)->toHaveCount(2)
        ->and(collect($this->llm->filters[1]['messages'])->last()['content'])->toContain('studio 2')
        ->and(proposedShows($run))->toHaveCount(7);
});

test('batasan yang tetap tidak jelas menghentikan run, bukan mengerjakan semua jadwal', function () {
    $run = filteredRun('Isi jadwal sepi studio 2', [FakeLlmClient::filter(), FakeLlmClient::filter()]);

    expect($run->status)->toBe('failed')
        ->and($run->error_code)->toBe('filter_unclear')
        ->and($run->proposals)->toBeEmpty()
        ->and($this->llm->requests)->toBe([]);
    Livewire::test(Assistant::class)->assertSee('Batasan di instruksi')->assertDontSee('filter_unclear');
});

test('film yang tidak dikenal tidak diabaikan walaupun jawaban lainnya salah', function () {
    $answer = FakeLlmClient::filter(['only_movies' => ['Avatar'], 'only_days' => ['sabtu']]);
    $run = filteredRun('Isi jadwal sepi film Avatar', [$answer, $answer]);

    expect($run->error_code)->toBe('filter_unclear')->and($run->proposals)->toBeEmpty();
});

test('jawaban yang tidak terbaca tidak menghalangi instruksi tanpa batasan', function (Closure $answer) {
    $run = filteredRun('Isi jadwal sepi minggu depan', [$answer(), $answer()]);

    expect($run->status)->toBe('completed')->and(proposedShows($run))->toHaveCount(21);
})->with([
    'teks biasa' => [fn () => FakeLlmClient::text('Tidak ada.')],
    'tool lain' => [fn () => FakeLlmClient::toolCall('propose_promo')],
    'rusak' => [fn () => LlmException::invalidResponse('Rusak.')],
    'film karangan AI' => [fn () => FakeLlmClient::filter(['only_movies' => ['Galaksi Ketujuh']])],
]);

test('LLM yang mati saat membaca batasan menggagalkan run', function () {
    Sleep::fake();
    $down = LlmException::unavailable('Mati.');

    expect(filteredRun('Isi jadwal sepi', [$down, $down])->error_code)->toBe('llm_unavailable');
});

test('instruksi yang hanya ingin melihat juga mengikuti batasannya', function () {
    $view = FakeLlmClient::toolCall('classify_request', ['want' => 'hanya_lihat']);
    $run = filteredRun('Cek jadwal sepi di Studio 2', [FakeLlmClient::filter(['only_studios' => ['Studio 2']])], propose: false, checkAnswers: ['classify_request' => $view]);

    expect($run->steps->pluck('tool')->take(2)->all())->toBe(['classify_request', 'set_filter'])
        ->and($run->steps->pluck('sequence')->all())->toBe([1, 2, 3, 4, 5])
        ->and($run->coverage['missed'])->toHaveCount(7);
});

test('nama promo tidak boleh menyebut film di luar batasan', function () {
    $run = filteredRun('Isi jadwal sepi film Galaksi Ketujuh', [FakeLlmClient::filter(['only_movies' => ['Galaksi Ketujuh']])]);
    $tool = app(ToolRegistry::class);
    $run->proposals()->delete();
    $context = app(AgentContext::class, ['run' => $run]);
    $context->markCompleted('get_showtime_occupancy');
    $context->markCompleted('get_active_promos');
    $propose = fn (string $name) => $tool->call('propose_promo', ['group' => 'A', 'name' => $name, 'reason' => 'Sepi.'], $context)->status;

    expect($propose('Promo Robo dan Rara'))->toBe('rejected')->and($propose('Hemat Galaksi Ketujuh'))->toBe('ok');
});

test('halaman menampilkan cakupan pekerjaan', function () {
    filteredRun('Isi jadwal sepi kecuali Studio 1', [FakeLlmClient::filter(['except_studios' => ['Studio 1']])]);

    Livewire::test(Assistant::class)->assertSee('Memahami batasan')->assertSee('kecuali Studio 1')->assertDontSee('Tidak ditemukan');
});

test('halaman menyebut bila tidak ada batasan', function () {
    filteredRun('Isi jadwal sepi minggu depan', []);

    Livewire::test(Assistant::class)->assertSee('Semua film, studio, dan hari');
});

test('laporan cadangan mengikuti batasan yang sudah terbaca', function () {
    $run = filteredRun('Isi jadwal sepi Studio 2', [FakeLlmClient::filter(['only_studios' => ['Studio 2']])], propose: false);
    $run->proposals()->delete();
    $run->update(['status' => 'failed', 'error_code' => 'llm_unavailable', 'coverage' => null]);

    Livewire::test(Assistant::class)->assertSee('7 jadwal sepi perlu promo');
});

/** Studio 1 dan 2 bertipe Reguler, sisanya Premiere. */
function studioTypes(): void
{
    Studio::where('name', 'Studio 3 Premiere')->update(['type' => 'Premiere']);
    Studio::create(['name' => 'Studio 5', 'type' => 'Premiere', 'capacity' => 20]);
}

test('tipe studio berarti semua studio bertipe itu', function (string $instruction, array $fields, array $only, array $except = []) {
    studioTypes();
    $filter = readFilter($instruction, $fields);

    expect($filter)->toBeInstanceOf(ShowtimeFilter::class)
        ->and($filter->only)->toBe($only)->and($filter->except)->toBe($except)->and($filter->unmatched)->toBe([]);
})->with([
    'tipe saja' => ['Isi jadwal sepi studio Premiere', ['only_studios' => ['Premiere']], ['studios' => ['Studio 3 Premiere', 'Studio 5']]],
    'dengan kata studio' => ['isi studio premiere', ['only_studios' => ['studio premiere']], ['studios' => ['Studio 3 Premiere', 'Studio 5']]],
    'dengan kata tipe' => ['Promo untuk studio bertipe premiere', ['only_studios' => ['tipe Premiere']], ['studios' => ['Studio 3 Premiere', 'Studio 5']]],
    'salah ketik' => ['isi studio premier', ['only_studios' => ['premier']], ['studios' => ['Studio 3 Premiere', 'Studio 5']]],
    'ditulis di kolom film' => ['isi studio premiere', ['only_movies' => ['premiere']], ['studios' => ['Studio 3 Premiere', 'Studio 5']]],
    'dua tipe sekaligus' => ['isi premiere dan reguler', ['only_studios' => ['premiere dan reguler']], ['studios' => ['Studio 1', 'Studio 2', 'Studio 3 Premiere', 'Studio 5']]],
    'kecuali tipe' => ['Isi jadwal sepi kecuali studio Premiere', ['except_studios' => ['Premiere']], [], ['studios' => ['Studio 3 Premiere', 'Studio 5']]],
    'tipe kecuali satu studionya' => ['Isi studio Reguler kecuali Studio 1', ['only_studios' => ['Reguler'], 'except_studios' => ['Studio 1']], ['studios' => ['Studio 1', 'Studio 2']], ['studios' => ['Studio 1']]],
    'nama studio yang memuat tipenya' => ['Isi Studio 3 Premiere', ['only_studios' => ['Studio 3 Premiere']], ['studios' => ['Studio 3 Premiere']]],
    'nomor dan tipe' => ['Isi studio 3 yang premiere', ['only_studios' => ['studio 3']], ['studios' => ['Studio 3 Premiere']]],
    'semua tipe berarti tanpa batasan' => ['Isi semua tipe studio', ['only_studios' => ['semua tipe studio']], []],
    'harga reguler bukan tipe studio' => ['Isi jadwal sepi, harga reguler tetap', [], []],
]);

test('usulan untuk satu tipe studio hanya berisi studio bertipe itu', function () {
    studioTypes();
    $run = filteredRun('Isi jadwal sepi studio Premiere', [FakeLlmClient::filter(['only_studios' => ['Premiere']])]);
    $shows = proposedShows($run);

    expect($shows)->toHaveCount(14)
        ->and(collect($shows)->pluck('studio.type')->unique()->all())->toBe(['Premiere'])
        ->and($run->coverage['missed'])->toBe([]);
    Livewire::test(Assistant::class)->assertSee('Hanya Studio 3 Premiere dan Studio 5');
});

test('jawaban yang melewatkan atau mencampur tipe studio ditolak', function (string $instruction, array $fields, string $problem) {
    studioTypes();

    expect(readFilter($instruction, $fields))->toBeString()->toContain($problem);
})->with([
    'tipe terlewat' => ['Isi jadwal sepi studio Premiere', [], 'premiere'],
    'tipe reguler terlewat' => ['Isi jadwal sepi studio reguler', [], 'reguler'],
    'tipe terlewat di samping studio lain' => ['Isi Studio 1 dan studio Premiere', ['only_studios' => ['Studio 1']], 'premiere'],
    'tipe karangan AI' => ['Isi jadwal sepi minggu depan', ['only_studios' => ['Premiere']], 'tidak ada di instruksi'],
    'tipe yang sama di hanya dan kecuali' => ['Isi studio Premiere', ['only_studios' => ['Premiere'], 'except_studios' => ['Premiere']], 'sekaligus'],
]);

test('tipe studio yang tidak ada tidak diganti dengan semua jadwal', function () {
    studioTypes();
    $run = filteredRun('Isi jadwal sepi studio Beludru', [FakeLlmClient::filter(['only_studios' => ['studio Beludru']])], propose: false);

    expect($run->proposals)->toBeEmpty()->and($run->showtimeFilter()->unmatched)->toBe(['studio Beludru']);
    Livewire::test(Assistant::class)->assertSee('tipe studio ini tidak ada');
});

test('tipe studio yang tetap terlewat menghentikan run', function () {
    studioTypes();
    $run = filteredRun('Isi jadwal sepi studio Premiere', [FakeLlmClient::filter(), FakeLlmClient::filter()]);

    expect($run->error_code)->toBe('filter_unclear')->and($run->proposals)->toBeEmpty();
});

test('besok dan lusa adalah periode, bukan hari tertentu', function (string $instruction, string $day) {
    $filter = readFilter($instruction, ['only_days' => [$day], 'except_movies' => ['Kurir Terakhir']]);

    expect($filter)->toBeInstanceOf(ShowtimeFilter::class)
        ->and($filter->only)->toBe([])->and($filter->except)->toBe(['movies' => ['Kurir Terakhir']]);
})->with([
    ['Isi jadwal sepi besok, selain Kurir Terakhir', 'besok'],
    ['Isi jadwal sepi lusa, selain Kurir Terakhir', 'lusa'],
]);

test('pertanyaan ulang menyertakan jawaban sebelumnya, supaya bagian yang benar tidak hilang', function () {
    studioTypes();
    $run = filteredRun('Isi premiere akhir pekan', [
        FakeLlmClient::filter(['only_days' => ['akhir_pekan']]),
        FakeLlmClient::filter(['only_days' => ['akhir_pekan'], 'only_studios' => ['premiere']]),
    ]);

    expect(collect($this->llm->filters[1]['messages'])->last()['content'])->toContain('"only_days":["akhir_pekan"]')->toContain('premiere')
        ->and($run->showtimeFilter()->only)->toEqual(['days' => ['akhir_pekan'], 'studios' => ['Studio 3 Premiere', 'Studio 5']]);
});

test('kata reguler tidak dibaca sebagai hari kerja atau nama studio', function (string $instruction, array $fields, array $only) {
    studioTypes();
    $filter = readFilter($instruction, $fields);

    expect($filter)->toBeInstanceOf(ShowtimeFilter::class)
        ->and($filter->only)->toBe($only)->and($filter->except)->toBe([])->and($filter->unmatched)->toBe([]);
})->with([
    'jadwal reguler' => ['jadwal reguler yang sepi', ['only_studios' => ['reguler'], 'only_days' => ['hari_kerja']], ['studios' => ['Studio 1', 'Studio 2']]],
    'harga reguler' => ['isi jadwal sepi, harga reguler jangan diubah', ['except_studios' => ['harga reguler']], []],
]);

test('hari reguler tetap ditanyakan ulang, karena bisa berarti hari kerja', function () {
    expect(readFilter('isi jadwal sepi di hari reguler', ['only_days' => ['hari_kerja']]))->toBeString();
});
