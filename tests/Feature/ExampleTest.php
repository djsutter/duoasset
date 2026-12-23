<?php

test('returns a successful response', function () {
    $response = $this->get('/');

    $response->assertStatus(200)
        ->assertSeeHtml('<nav class="flex items-center justify-center gap-4">')
        ->assertSee('Log in');
});
