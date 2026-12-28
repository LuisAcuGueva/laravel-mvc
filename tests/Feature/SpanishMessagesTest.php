<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Tests\TestCase;

class SpanishMessagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_framework_validation_message_is_translated(): void
    {
        $english = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
        $spanish = require lang_path('es/validation.php');

        $missing = array_diff_key(
            Arr::dot(Arr::except($english, ['custom', 'attributes'])),
            Arr::dot($spanish),
        );

        $this->assertSame([], array_keys($missing));
    }

    public function test_api_answers_in_spanish(): void
    {
        $this->postJson('/api/v1/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'El campo email es obligatorio. (y 1 error más)')
            ->assertJsonPath('errors.password.0', 'El campo contraseña es obligatorio.');

        $this->getJson('/api/v1/no-existe')->assertNotFound()->assertJsonPath('message', 'No encontrado.');
        $this->getJson('/api/v1/auth/login')->assertStatus(405)->assertJsonPath('message', 'Método no permitido.');
    }
}
