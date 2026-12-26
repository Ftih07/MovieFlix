<?php

use App\Models\Post;
use App\Models\User;

function shownPostContent(string $content): string
{
    $post = Post::create(['author_id' => User::factory()->create()->id, 'title' => 'Kabar', 'slug' => 'kabar', 'content' => $content, 'type' => 'article', 'status' => 'published']);

    return test()->get(route('posts.show', $post->slug))->assertOk()->inertiaProps('post.content');
}

test('isi artikel yang bisa menjalankan skrip dibuang saat ditampilkan', function (string $content, string $forbidden) {
    expect(shownPostContent('<p>Aman</p>'.$content))->toContain('<p>Aman</p>')->not->toContain($forbidden);
})->with([
    'skrip' => ['<script>alert(1)</script>', 'alert'],
    'atribut kejadian' => ['<img src="/storage/a.png" onerror="alert(1)">', 'onerror'],
    'tautan javascript' => ['<a href="javascript:alert(1)">klik</a>', 'javascript:'],
    'bingkai' => ['<iframe src="https://contoh.test"></iframe>', 'iframe'],
    'svg' => ['<svg onload="alert(1)"></svg>', 'svg'],
    'formulir' => ['<form action="https://contoh.test"><input name="password"></form>', '<input'],
]);

test('format dari editor artikel tetap tampil', function (string $content) {
    expect(shownPostContent($content))->toBe($content);
})->with([
    'judul dan teks' => '<h2>Judul</h2><h3>Kecil</h3><p>Biasa <strong>tebal</strong> <em>miring</em> <u>garis</u> <s>coret</s> H<sub>2</sub>O m<sup>2</sup></p>',
    'daftar' => '<ul><li><p>Satu</p></li></ul><ol start="3"><li><p>Dua</p></li></ol>',
    'kutipan dan kode' => '<blockquote><p>Kutipan</p></blockquote><pre><code>kode</code></pre>',
    'tautan' => '<p><a target="_blank" rel="noopener noreferrer nofollow" href="https://contoh.test/a?b&#61;1">luar</a> <a href="/movies">dalam</a></p>',
    'perataan' => '<p style="text-align: center">Tengah</p>',
    'gambar' => '<p><img src="/storage/post-content/a.png" alt="Poster" width="300" height="200" /></p>',
    'tabel' => '<table><tbody><tr><th colspan="2" rowspan="1"><p>A</p></th></tr><tr><td colspan="1" rowspan="1"><p>B</p></td></tr></tbody></table>',
]);

test('artikel panjang tidak terpotong', function () {
    $content = str_repeat('<p>'.str_repeat('kata ', 200).'akhir</p>', 100);

    expect(shownPostContent($content))->toBe($content);
});
