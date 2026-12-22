<?php

// SEC-12: /auth/login, /auth/register, /auth/send-password-link and
// /auth/reset-password (plus the OAuth/phone provider endpoints) used to
// rely solely on the app-wide API rate limit, far too loose to slow down
// brute-force/credential-stuffing or registration/reset-email spam. Each
// now carries its own dedicated throttle:5,1.

it('throttles repeated login attempts', function () {
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/auth/login', [
            'id' => 'nobody@example.com',
            'password' => 'wrong',
        ])->assertStatus(403);
    }

    $this->postJson('/api/auth/login', [
        'id' => 'nobody@example.com',
        'password' => 'wrong',
    ])->assertStatus(429);
});

it('throttles repeated registration attempts', function () {
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/auth/register', [
            'email' => "user{$i}@example.com",
        ]);
    }

    $this->postJson('/api/auth/register', [
        'email' => 'user-over-limit@example.com',
    ])->assertStatus(429);
});

it('throttles repeated password reset link requests', function () {
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/auth/send-password-link', [
            'email' => 'nobody@example.com',
        ]);
    }

    $this->postJson('/api/auth/send-password-link', [
        'email' => 'nobody@example.com',
    ])->assertStatus(429);
});

it('counts the codes apart from the sign-ins', function () {
    foreach (range(1, 10) as $i) {
        $this->postJson('/api/auth/login/code', ['token' => 'x', 'code' => '000000'])->assertForbidden();
    }

    $this->postJson('/api/auth/login/code', ['token' => 'x', 'code' => '000000'])->assertStatus(429);
    $this->postJson('/api/auth/login/code/resend', ['token' => 'x'])->assertForbidden();
    $this->postJson('/api/auth/login', ['id' => 'nobody', 'password' => 'x'])->assertForbidden();
});
