<?php

namespace Tests\Feature\Security;

use App\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AuthenticatesWithJwt;
use Tests\TestCase;

/** Un campo que llega como lista no puede tumbar la aplicación (500). */
class HostileInputTest extends TestCase
{
    use AuthenticatesWithJwt, RefreshDatabase;

    public function test_login_rejects_lists_instead_of_text(): void
    {
        foreach ([['email' => ['x'], 'password' => 'y'], ['email' => 'a@b.com', 'password' => ['y']]] as $data) {
            $this->postJson('/api/v1/auth/login', $data)->assertUnprocessable();
            $this->from('/login')->followingRedirects()->post('/login', $data)->assertOk();
        }
    }

    public function test_forms_reject_lists_instead_of_text(): void
    {
        $this->signIn();
        $client = Client::factory()->create();
        $list = ['x'];

        $this->from('/clients/create')->followingRedirects()
            ->post('/clients', ['name' => $list, 'email' => $list, 'phone' => $list, 'address' => $list])->assertOk();
        $this->from("/clients/{$client->id}/edit")->followingRedirects()
            ->put("/clients/{$client->id}", ['name' => $list, 'email' => $list, 'phone' => $list, 'address' => $list])->assertOk();
        $this->from('/account/password')->followingRedirects()
            ->put('/account/password', ['current_password' => $list, 'password' => $list, 'password_confirmation' => $list])->assertOk();
        $this->followingRedirects()->get('/audit?from[]=x&to[]=x&session[]=x&subject_type[]=x&subject_id[]=x&user[]=x&event[]=x')->assertOk();
    }
}
