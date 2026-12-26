<?php

use Inertia\Testing\AssertableInertia as Assert;

test('kebijakan privasi terbuka tanpa login', function () {
    // Google hanya mau menerbitkan login-nya bila halaman ini bisa dibuka siapa pun
    $this->get('/privacy')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Privacy', false));

    expect(resource_path('js/pages/Privacy.tsx'))->toBeFile();
});

test('footer situs menautkan kebijakan privasi', function () {
    expect(file_get_contents(resource_path('js/layouts/MainLayout.tsx')))->toContain('href="/privacy"');
});
