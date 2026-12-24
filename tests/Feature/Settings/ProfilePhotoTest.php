<?php

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\FileUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    Storage::disk('public')->put('avatars/lama.jpg', 'foto lama');
    $this->user = User::factory()->create(['profile_image' => 'avatars/lama.jpg']);
});

/** Kirim formulir profil seperti browser: POST dengan _method=patch. */
function submitProfile(mixed $photo): TestResponse
{
    return test()->actingAs(test()->user)
        ->from('/settings/profile')
        ->post('/settings/profile', [
            '_method' => 'patch',
            'name' => 'Nama Baru',
            'email' => test()->user->email,
            'profile_image' => $photo,
        ]);
}

/** Berkas sungguhan, supaya tipenya dibaca dari isi dan bukan dari nama seperti pada UploadedFile::fake(). */
function realUpload(string $name, string $content, string $clientMime): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'foto');
    file_put_contents($path, $content);

    return new UploadedFile($path, $name, $clientMime, null, true);
}

function expectOldPhotoKept(): void
{
    expect(test()->user->fresh()->profile_image)->toBe('avatars/lama.jpg')
        ->and(Storage::disk('public')->allFiles())->toBe(['avatars/lama.jpg']);
}

test('foto jpg, jpeg, png, dan webp diterima dan menggantikan berkas lama', function (string $extension) {
    $image = UploadedFile::fake()->image('foto.'.$extension, 20, 20);

    submitProfile(realUpload('foto.'.$extension, $image->getContent(), 'application/octet-stream'))
        ->assertSessionHasNoErrors()
        ->assertRedirect('/settings/profile');

    $path = $this->user->fresh()->profile_image;

    expect($path)->toStartWith('avatars/')->not->toBe('avatars/lama.jpg')
        ->and(pathinfo($path, PATHINFO_EXTENSION))->toBeIn(['jpg', 'png', 'webp'])
        ->and(Storage::disk('public')->allFiles())->toBe([$path]);
})->with(['jpg', 'jpeg', 'png', 'webp']);

test('berkas selain foto yang diizinkan ditolak', function (string $name, string $content, string $clientMime) {
    submitProfile(realUpload($name, $content, $clientMime))->assertSessionHasErrors('profile_image');

    expectOldPhotoKept();
    expect($this->user->fresh()->name)->not->toBe('Nama Baru');
})->with([
    'svg' => ['foto.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>', 'image/svg+xml'],
    'svg bernama jpg' => ['foto.jpg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>', 'image/jpeg'],
    'html' => ['foto.html', '<!DOCTYPE html><html><body>uji</body></html>', 'text/html'],
    'html bernama png' => ['foto.png', '<!DOCTYPE html><html><body>uji</body></html>', 'image/png'],
    'gif' => ['foto.gif', base64_decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw=='), 'image/gif'],
    'php' => ['foto.php', '<?php echo 1;', 'image/jpeg'],
]);

test('ukuran foto dibatasi 2 MB', function (int $kilobytes, bool $accepted) {
    $response = submitProfile(UploadedFile::fake()->image('foto.jpg')->size($kilobytes));

    if ($accepted) {
        $response->assertSessionHasNoErrors();
        expect($this->user->fresh()->profile_image)->not->toBe('avatars/lama.jpg');
    } else {
        $response->assertSessionHasErrors('profile_image');
        expectOldPhotoKept();
    }
})->with(['tepat 2 MB' => [2048, true], 'lebih dari 2 MB' => [2049, false]]);

test('foto lama tetap ada saat formulir disimpan tanpa foto baru', function () {
    submitProfile(null)->assertSessionHasNoErrors();

    expectOldPhotoKept();
    expect($this->user->fresh()->name)->toBe('Nama Baru');
});

test('kolom foto tidak bisa diisi dengan teks', function () {
    submitProfile('avatars/milik-orang-lain.jpg')->assertSessionHasErrors('profile_image');

    expectOldPhotoKept();
});

test('foto lama tetap ada bila foto baru gagal disimpan', function () {
    $disk = Mockery::mock(Storage::disk('public'))->makePartial();
    $disk->shouldReceive('putFileAs')->once()->andReturn(false);
    Storage::set('public', $disk);

    submitProfile(UploadedFile::fake()->image('foto.jpg'))->assertSessionHasErrors('profile_image');

    expectOldPhotoKept();
});

test('mengganti foto dari akun sosial tidak menghapus berkas apa pun', function () {
    $this->user->update(['profile_image' => 'https://example.com/foto.jpg']);

    submitProfile(UploadedFile::fake()->image('foto.jpg'))->assertSessionHasNoErrors();

    Storage::disk('public')->assertExists('avatars/lama.jpg');
    Storage::disk('public')->assertExists($this->user->fresh()->profile_image);
});

test('foto profil di panel admin hanya bisa dilihat dan memakai batas yang sama', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));

    Livewire::test(ListUsers::class)
        ->mountAction(TestAction::make('view')->table($this->user))
        ->assertFormFieldExists('profile_image', fn (FileUpload $field): bool => $field->isDisabled()
            && $field->getAcceptedFileTypes() === ['image/jpeg', 'image/png', 'image/webp']
            && $field->getMaxSize() === 2048);
});
