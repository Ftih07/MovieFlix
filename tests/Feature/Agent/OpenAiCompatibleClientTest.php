<?php

use App\Services\Agent\LlmClient;
use App\Services\Agent\LlmException;
use App\Services\Agent\OpenAiCompatibleClient;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Http;

const LLM_KEY = 'kunci-palsu-untuk-test';

beforeEach(function () {
    config(['agent.llm' => [
        'base_url' => 'https://llm.test/v1',
        'model' => 'model-uji',
        'api_key' => LLM_KEY,
        'reasoning_effort' => 'none',
        'timeout' => 120,
    ]]);
});

function llmAnswer(array $message = ['role' => 'assistant', 'content' => 'Selesai.']): array
{
    return ['choices' => [['message' => $message]], 'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5]];
}

/** Memanggil LLM dan mengembalikan kesalahannya. */
function llmFailure(): LlmException
{
    try {
        app(LlmClient::class)->chat([['role' => 'user', 'content' => 'Halo']], []);
    } catch (LlmException $e) {
        return $e;
    }

    throw new RuntimeException('LlmException tidak muncul.');
}

test('permintaan dikirim sesuai format OpenAI', function () {
    Http::fake(['llm.test/*' => Http::response(llmAnswer())]);
    $messages = [['role' => 'system', 'content' => 'Anda agen bioskop.'], ['role' => 'user', 'content' => 'Isi jadwal sepi — diskon 30%']];
    $tools = [['type' => 'function', 'function' => ['name' => 'get_active_promos', 'description' => 'Promo aktif', 'parameters' => ['type' => 'object', 'properties' => (object) []]]]];

    $response = app(LlmClient::class)->chat($messages, $tools);

    expect(app(LlmClient::class))->toBeInstanceOf(OpenAiCompatibleClient::class)
        ->and($response->text())->toBe('Selesai.')
        ->and($response->promptTokens)->toBe(10);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === 'https://llm.test/v1/chat/completions'
        && $request->hasHeader('Authorization', 'Bearer '.LLM_KEY)
        && $request->hasHeader('Content-Type', 'application/json')
        && json_decode($request->body(), true) === [
            'model' => 'model-uji',
            'messages' => $messages,
            'reasoning_effort' => 'none',
            'tools' => json_decode(json_encode($tools), true),
        ]
        // Skema tanpa argumen harus tetap objek, bukan []
        && str_contains($request->body(), '"properties":{}'));
});

test('pengaturan yang kosong tidak ikut dikirim', function () {
    config(['agent.llm.api_key' => null, 'agent.llm.reasoning_effort' => null]);
    Http::fake(['llm.test/*' => Http::response(llmAnswer())]);

    app(LlmClient::class)->chat([['role' => 'user', 'content' => 'Halo']], []);

    Http::assertSent(fn (Request $request) => ! $request->hasHeader('Authorization')
        && array_keys(json_decode($request->body(), true)) === ['model', 'messages']);
});

test('pesan asisten dikirim balik utuh', function () {
    $message = '{"role":"assistant","content":"","tool_calls":[{"id":"call_1","type":"function","function":{"name":"set_plan","arguments":"{\"steps\": [\"Baca jadwal\"]}"},"extra_content":{"google":{"thought_signature":"dGFuZGE/PT0="},"kosong":{}}}],"field_baru":{"daftar":[],"objek":{},"angka":1.0}}';
    Http::fake(['llm.test/*' => Http::sequence()
        ->push('{"choices":[{"message":'.$message.'}]}')
        ->push(llmAnswer())]);
    $client = app(LlmClient::class);
    $user = ['role' => 'user', 'content' => 'Isi jadwal sepi'];

    $first = $client->chat([$user], []);
    $client->chat([$user, $first->message, ['role' => 'tool', 'tool_call_id' => $first->toolCalls[0]->id, 'content' => '{"ok":true}']], []);

    $body = Http::recorded()[1][0]->body();
    expect($body)->toContain($message)
        ->and(json_decode($body, true)['messages'][2])->toBe(['role' => 'tool', 'tool_call_id' => 'call_1', 'content' => '{"ok":true}']);
});

test('teks yang rusak tidak menggagalkan permintaan', function () {
    Http::fake(['llm.test/*' => Http::response(llmAnswer())]);

    // Judul film yang terpotong di tengah karakter
    app(LlmClient::class)->chat([['role' => 'user', 'content' => "Film \xC3"]], []);

    Http::assertSent(fn (Request $request) => json_decode($request->body(), true)['messages'][0]['content'] === "Film \u{FFFD}");
});

test('batas waktu memakai yang lebih kecil dan tidak pernah nol', function (?int $maxSeconds, int $expected) {
    $options = [];
    Http::fake(function (Request $request, array $sent) use (&$options) {
        $options = $sent;

        return Http::response(llmAnswer());
    });

    app(LlmClient::class)->chat([['role' => 'user', 'content' => 'Halo']], [], $maxSeconds);

    // Nol berarti tanpa batas
    expect($options['timeout'])->toBe($expected)
        ->and($options['connect_timeout'])->toBe(min(10, $expected));
})->with([
    'tanpa sisa waktu run' => [null, 120],
    'sisa waktu lebih kecil' => [45, 45],
    'sisa waktu lebih besar' => [200, 120],
    'waktu habis' => [0, 1],
    'waktu lewat' => [-5, 1],
]);

test('LLM yang mati atau kehabisan waktu menjadi kesalahan yang dikenali', function () {
    Http::fake(['llm.test/*' => Http::failedConnection('cURL error 28: Operation timed out for https://llm.test/v1')]);

    $e = llmFailure();

    expect($e->errorCode)->toBe('llm_unavailable')
        ->and($e->getMessage())->not->toContain('llm.test')
        ->and($e->getPrevious())->not->toBeNull();
    // Percobaan ulang diputuskan AgentRunner, karena bergantung pada sisa waktu run
    Http::assertSentCount(1);
});

test('kode kesalahan penyedia ikut disebut', function (int $status, mixed $body, string $detail) {
    Http::fake(['llm.test/*' => Http::response($body, $status)]);

    $e = llmFailure();

    expect($e->errorCode)->toBe('llm_unavailable')
        ->and($e->getMessage())->toContain((string) $status)
        ->and($e->getMessage())->toContain($detail);
})->with([
    'kuota habis' => [429, ['error' => ['message' => 'Quota exceeded']], 'Quota exceeded'],
    'Gemini membungkusnya dalam daftar' => [400, [['error' => ['code' => 400, 'message' => 'Missing thought_signature']]], 'Missing thought_signature'],
    'model tidak ada' => [404, ['error' => ['message' => 'model not found']], 'model not found'],
    'halaman kesalahan proxy' => [502, '<html>Bad Gateway</html>', ''],
]);

test('batas permintaan membawa waktu tunggunya', function (array $body, array $headers, bool $limited, ?int $seconds) {
    Http::fake(['llm.test/*' => Http::response($body, 429, $headers)]);

    expect(llmFailure())->isRateLimited->toBe($limited)->retryAfter->toBe($seconds);
})->with([
    'Gemini per menit' => [[['error' => ['code' => 429, 'message' => 'Quota', 'details' => [
        ['violations' => [['quotaId' => 'GenerateRequestsPerMinutePerProjectPerModel-FreeTier']]],
        ['@type' => 'type.googleapis.com/google.rpc.RetryInfo', 'retryDelay' => '34.4s'],
    ]]]], [], true, 35],
    // Menunggu tidak ada gunanya sebelum hari berganti
    'Gemini per hari' => [[['error' => ['code' => 429, 'message' => 'Quota', 'details' => [
        ['violations' => [['quotaId' => 'GenerateRequestsPerDayPerProjectPerModel-FreeTier']]],
        ['retryDelay' => '20s'],
    ]]]], [], false, null],
    'header' => [['error' => ['message' => 'Quota']], ['Retry-After' => '7'], true, 7],
    'header tanggal' => [['error' => ['message' => 'Quota']], ['Retry-After' => 'Fri, 25 Dec 2026 12:00:00 GMT'], true, null],
    'tanpa keterangan' => [['error' => 'Quota'], [], true, null],
    'keterangan rusak' => [['error' => ['details' => ['x', ['retryDelay' => ['x']]]]], [], true, null],
]);

test('kunci API tidak pernah muncul di pesan kesalahan', function () {
    Http::fake(['llm.test/*' => Http::response(['error' => ['message' => 'Incorrect API key provided: '.LLM_KEY.str_repeat(' x', 1000)]], 401)]);

    expect($message = llmFailure()->getMessage())->not->toContain(LLM_KEY)
        ->and(mb_strlen($message))->toBeLessThan(400);
});

test('jawaban sukses yang tidak bisa dibaca dibedakan dari LLM yang mati', function () {
    Http::fake(['llm.test/*' => Http::response('<html>Halaman login wifi</html>')]);

    expect(llmFailure()->errorCode)->toBe('llm_invalid_response');
});

test('alamat atau model yang belum diisi ditolak tanpa memanggil jaringan', function (string $key) {
    config(["agent.llm.{$key}" => null]);
    Http::fake();

    $e = llmFailure();

    expect($e->errorCode)->toBe('llm_unavailable')->and($e->getMessage())->toContain('LLM_'.strtoupper($key));
    Http::assertNothingSent();
})->with(['base_url', 'model']);

test('test tidak bisa memanggil LLM sungguhan', function () {
    // Berlaku untuk semua test di tests/Feature, lewat tests/Pest.php
    expect(fn () => app(LlmClient::class)->chat([['role' => 'user', 'content' => 'Halo']], []))
        ->toThrow(StrayRequestException::class);
});
