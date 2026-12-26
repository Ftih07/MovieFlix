<?php

use App\Models\Post;
use App\Models\PostComment;
use App\Models\User;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->actingAs($this->reader = User::factory()->create());
    $this->post = articleFor('published');
});

function articleFor(string $status, array $values = []): Post
{
    $number = Post::count() + 1;

    return Post::create($values + [
        'author_id' => User::factory()->create()->id, 'title' => "Artikel {$number}", 'slug' => "artikel-{$number}",
        'content' => 'Isi', 'type' => 'article', 'status' => $status,
    ]);
}

function writeComment(Post $post, ?int $parentId = null): TestResponse
{
    return test()->post(route('posts.comment', $post), ['content' => 'Halo', 'parent_id' => $parentId]);
}

function existingComment(Post $post, array $values = []): PostComment
{
    return $post->comments()->create($values + ['user_id' => test()->reader->id, 'content' => 'Komentar', 'is_approved' => true]);
}

test('komentar dan balasan di artikel yang terbit tersimpan', function () {
    writeComment($this->post)->assertSessionHasNoErrors();
    $comment = PostComment::sole();
    writeComment($this->post, $comment->id)->assertSessionHasNoErrors();

    expect($comment->replies()->count())->toBe(1);
});

test('artikel yang belum terbit tidak bisa dikomentari', function (string $status, array $values) {
    writeComment(articleFor($status, $values))->assertNotFound();

    expect(PostComment::count())->toBe(0);
})->with([
    'draf' => ['draft', []],
    'arsip' => ['archived', []],
    'terjadwal' => ['published', ['scheduled_at' => '2099-01-01 00:00:00']],
]);

test('balasan hanya bisa ke komentar utama yang tampil di artikel yang sama', function (Closure $parent) {
    $parentId = $parent();
    $before = PostComment::count();

    writeComment($this->post, $parentId)->assertSessionHasErrors('parent_id');

    expect(PostComment::count())->toBe($before);
})->with([
    'artikel lain' => [fn () => existingComment(articleFor('published'))->id],
    'komentar disembunyikan' => [fn () => existingComment(test()->post, ['is_approved' => false])->id],
    'komentar dihapus' => [fn () => tap(existingComment(test()->post))->delete()->id],
    'balasan' => [fn () => existingComment(test()->post, ['parent_id' => existingComment(test()->post)->id])->id],
    'tidak ada' => [fn () => 999],
]);
