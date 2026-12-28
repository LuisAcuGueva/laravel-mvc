<?php

namespace Tests\Feature\Security;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AuthenticatesWithJwt;
use Tests\TestCase;

/** SQLite y PostgreSQL distinguen mayúsculas: el correo se guarda y se compara en minúsculas. */
class EmailCaseTest extends TestCase
{
    use AuthenticatesWithJwt, RefreshDatabase;

    public function test_client_email_cannot_be_duplicated_by_changing_case(): void
    {
        $this->signIn();
        $this->post('/clients', ['name' => 'Ana', 'email' => 'Ana@Example.com'])->assertSessionHasNoErrors();
        $this->post('/clients', ['name' => 'Otra', 'email' => 'ANA@EXAMPLE.COM'])->assertSessionHasErrors('email');

        $ana = Client::sole();
        $this->assertSame('ana@example.com', $ana->email);
        $this->put("/clients/{$ana->id}", ['name' => 'Ana', 'email' => 'ANA@example.com'])->assertSessionHasNoErrors();

        $other = Client::factory()->create();
        $this->put("/clients/{$other->id}", ['name' => 'X', 'email' => 'aNa@example.com'])->assertSessionHasErrors('email');
    }

    public function test_login_ignores_email_case(): void
    {
        $user = User::factory()->create(['email' => 'Marta@Example.com']);

        $this->assertSame('marta@example.com', $user->email);
        $this->postJson('/api/v1/auth/login', ['email' => 'MARTA@example.com', 'password' => 'password'])->assertOk();
    }
}
