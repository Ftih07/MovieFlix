<?php

use App\Services\Agent\LlmClient;
use App\Services\Agent\LlmException;
use App\Services\Agent\LlmResponse;
use Dotenv\Dotenv;
use Tests\Support\FakeLlmClient;

/** Isi respons /chat/completions dengan satu pesan asisten. */
function completionJson(string $message, string $usage = '{"prompt_tokens":120,"completion_tokens":30,"total_tokens":150}'): string
{
    return '{"id":"chatcmpl-1","choices":[{"index":0,"message":'.$message.',"finish_reason":"stop"}],"usage":'.$usage.'}';
}

function toolCallJson(string $arguments): string
{
    return completionJson('{"role":"assistant","content":null,"tool_calls":[{"id":"call_1","type":"function","function":{"name":"get_top_snacks","arguments":'.json_encode($arguments).'}}]}');
}

/** config/agent.php bila .env hanya berisi nilai ini. */
function agentConfig(array $env = []): array
{
    $keys = array_filter(
        array_unique([...array_keys($_ENV), ...array_keys($_SERVER), ...array_keys(getenv()), ...array_keys($env)]),
        fn ($key) => str_starts_with((string) $key, 'LLM_') || str_starts_with((string) $key, 'AGENT_'),
    );
    $before = [$_ENV, $_SERVER, collect($keys)->mapWithKeys(fn ($key) => [$key => getenv($key)])->all()];

    try {
        foreach ($keys as $key) {
            unset($_ENV[$key], $_SERVER[$key]);
            putenv($key);
        }
        foreach ($env as $key => $value) {
            $_ENV[$key] = $_SERVER[$key] = $value;
        }

        return require config_path('agent.php');
    } finally {
        [$_ENV, $_SERVER, $process] = $before;
        foreach ($process as $key => $value) {
            putenv($value === false ? $key : "{$key}={$value}");
        }
    }
}

test('jawaban teks terbaca beserta jumlah tokennya', function () {
    $response = LlmResponse::fromJson(completionJson('{"role":"assistant","content":" Tidak ada jadwal sepi. "}'));

    expect($response->text())->toBe('Tidak ada jadwal sepi.')
        ->and($response->toolCalls)->toBe([])
        ->and($response->promptTokens)->toBe(120)
        ->and($response->completionTokens)->toBe(30);
});

test('beberapa tool call terbaca berurutan', function () {
    $response = LlmResponse::fromJson(completionJson('{"role":"assistant","content":null,"tool_calls":[
        {"id":"call_1","type":"function","function":{"name":"set_plan","arguments":"{\"steps\":[\"Baca jadwal\",\"Usulkan promo\"]}"}},
        {"id":"call_2","type":"function","function":{"name":"get_active_promos","arguments":"{}"}}
    ]}'));

    expect($response->text())->toBe('')
        ->and($response->toolCalls)->toHaveCount(2)
        ->and($response->toolCalls[0]->id)->toBe('call_1')
        ->and($response->toolCalls[0]->name)->toBe('set_plan')
        ->and($response->toolCalls[0]->arguments)->toBe(['steps' => ['Baca jadwal', 'Usulkan promo']])
        ->and($response->toolCalls[1]->name)->toBe('get_active_promos')
        ->and($response->toolCalls[1]->arguments)->toBe([]);
});

test('pesan asisten tersimpan utuh, termasuk field yang tidak dikenal', function () {
    // Gemini menolak permintaan berikutnya bila tanda tangannya hilang; {} tidak boleh berubah menjadi []
    $message = '{"role":"assistant","content":null,"tool_calls":[{"id":"call_1","type":"function","function":{"name":"set_plan","arguments":"{\"steps\": []}"},"extra_content":{"google":{"thought_signature":"dGFuZGE="},"kosong":{}}}],"field_baru":{"daftar":[],"objek":{}}}';

    expect(json_encode(LlmResponse::fromJson(completionJson($message))->message, JSON_UNESCAPED_SLASHES))->toBe($message);
});

test('argumen yang bukan objek JSON ditandai tidak terbaca', function (string $arguments) {
    // Bukan kesalahan respons: tool call-nya masih bisa dijawab dengan pesan kesalahan
    expect(LlmResponse::fromJson(toolCallJson($arguments))->toolCalls[0]->arguments)->toBeNull();
})->with(['terpotong' => '{"limit": 5', 'teks' => '"lima"', 'angka' => '5', 'daftar' => '[5]', 'null' => 'null']);

test('argumen kosong dianggap tanpa argumen', function (string $arguments) {
    expect(LlmResponse::fromJson(toolCallJson($arguments))->toolCalls[0]->arguments)->toBe([]);
})->with(['objek kosong' => '{}', 'teks kosong' => '', 'spasi' => ' ']);

test('jumlah token nol bila penyedia tidak mengirimnya', function () {
    $response = LlmResponse::fromJson(completionJson('{"role":"assistant","content":"Selesai."}', 'null'));

    expect($response->promptTokens)->toBe(0)->and($response->completionTokens)->toBe(0);
});

test('respons yang tidak bisa dibaca menjadi kesalahan yang dikenali', function (string $json) {
    expect(fn () => LlmResponse::fromJson($json))
        ->toThrow(fn (LlmException $e) => expect($e->errorCode)->toBe('llm_invalid_response'));
})->with([
    'bukan JSON' => '<html>502 Bad Gateway</html>',
    'kosong' => '',
    'bukan objek' => '"halo"',
    'tanpa choices' => '{"error":{"message":"gagal"}}',
    'choices kosong' => '{"choices":[]}',
    'pesan bukan objek' => '{"choices":[{"message":"halo"}]}',
    'tanpa teks dan tool' => '{"choices":[{"message":{"role":"assistant","content":""}}]}',
    'tool_calls bukan daftar' => '{"choices":[{"message":{"role":"assistant","tool_calls":"set_plan"}}]}',
    'tool tanpa nama' => '{"choices":[{"message":{"role":"assistant","tool_calls":[{"id":"call_1","function":{"arguments":"{}"}}]}}]}',
    'tool tanpa id' => '{"choices":[{"message":{"role":"assistant","tool_calls":[{"function":{"name":"set_plan","arguments":"{}"}}]}}]}',
]);

test('klien palsu memutar respons berurutan dan mencatat permintaannya', function () {
    $fake = new FakeLlmClient(
        FakeLlmClient::toolCalls(['set_plan', ['steps' => ['Baca jadwal']]], ['get_active_promos']),
        FakeLlmClient::text('Selesai.'),
    );
    $this->app->instance(LlmClient::class, $fake);
    $client = app(LlmClient::class);
    $tools = [['type' => 'function', 'function' => ['name' => 'set_plan']]];

    $first = $client->chat([['role' => 'user', 'content' => 'Isi jadwal sepi']], $tools);
    $second = $client->chat([['role' => 'user', 'content' => 'Isi jadwal sepi'], $first->message], $tools);

    expect(array_map(fn ($call) => [$call->name, $call->arguments], $first->toolCalls))
        ->toBe([['set_plan', ['steps' => ['Baca jadwal']]], ['get_active_promos', []]])
        ->and($first->toolCalls[0]->id)->not->toBe($first->toolCalls[1]->id)
        ->and($second->text())->toBe('Selesai.')
        ->and($fake->requests)->toHaveCount(2)
        ->and($fake->requests[0]['tools'])->toBe($tools)
        ->and($fake->requests[1]['messages'][1])->toBe($first->message)
        ->and($fake->remaining())->toBe(0);
});

test('klien palsu bisa meniru LLM yang mati lalu pulih', function () {
    $fake = new FakeLlmClient(LlmException::unavailable('Waktu habis.'), FakeLlmClient::text('Pulih.'));

    expect(fn () => $fake->chat([], []))
        ->toThrow(fn (LlmException $e) => expect($e->errorCode)->toBe('llm_unavailable'))
        ->and($fake->chat([], [])->text())->toBe('Pulih.');
});

test('klien palsu menggagalkan test bila dipanggil melebihi naskah', function () {
    expect(fn () => (new FakeLlmClient)->chat([], []))->toThrow(LogicException::class);
});

test('nilai bawaan konfigurasi agen sesuai rancangan', function () {
    expect(agentConfig())->toBe([
        'enabled' => true,
        'llm' => [
            'base_url' => null,
            'model' => null,
            'api_key' => null,
            'reasoning_effort' => null,
            'timeout' => 120,
        ],
        'max_discount_percent' => 30,
        'discount_tiers' => '10:30,20:20,30:10',
        'max_quota' => 100,
        'max_discount_tickets' => 4,
        'run_limit' => 5,
        'daily_token_limit' => 500000,
    ]);
});

test('konfigurasi agen membaca .env, dan baris kosong tidak mematikan batas waktu', function () {
    $config = agentConfig([
        'AGENT_ENABLED' => 'false',
        'AGENT_MAX_DISCOUNT_PERCENT' => '15',
        'AGENT_RUN_LIMIT' => '',
        'AGENT_DAILY_TOKEN_LIMIT' => '0',
        'LLM_BASE_URL' => 'https://llm.test/v1/',
        'LLM_API_KEY' => '',
        'LLM_TIMEOUT' => '',
    ]);

    expect($config['enabled'])->toBeFalse()
        ->and($config['max_discount_percent'])->toBe(15)
        ->and($config['run_limit'])->toBe(5)
        ->and($config['daily_token_limit'])->toBe(0)
        ->and($config['llm']['base_url'])->toBe('https://llm.test/v1')
        ->and($config['llm']['api_key'])->toBeNull()
        ->and($config['llm']['timeout'])->toBe(120);
});

test('.env.example memuat semua pengaturan agen tanpa alamat dan kunci', function () {
    $example = Dotenv::parse((string) file_get_contents(base_path('.env.example')));
    preg_match_all("/env\('([A-Z_]+)'/", (string) file_get_contents(config_path('agent.php')), $keys);

    expect($example)->toHaveKeys($keys[1])
        ->and($example['LLM_BASE_URL'])->toBe('')
        ->and($example['LLM_API_KEY'])->toBe('');

    // Nilai contoh sama dengan nilai bawaan
    $limits = fn (array $config) => array_diff_key($config, ['llm' => true]);
    expect($limits(agentConfig($example)))->toBe($limits(agentConfig()));
});
