<?php

namespace Tests\Feature\Security;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Concerns\AuthenticatesWithJwt;
use Tests\TestCase;

class CspViewsTest extends TestCase
{
    use AuthenticatesWithJwt, RefreshDatabase;

    public function test_views_have_no_inline_styles_or_scripts(): void
    {
        foreach (File::allFiles(resource_path('views')) as $view) {
            $this->assertDoesNotMatchRegularExpression(
                '/<style\b|\sstyle\s*=|\son[a-z]+\s*=|<script(?![^>]*\ssrc=)/i',
                $view->getContents(),
                $view->getRelativePathname(),
            );
        }
    }

    public function test_delete_form_asks_for_confirmation_and_header_offers_logout(): void
    {
        $this->signIn(User::factory()->create(['name' => 'Marta Ruiz']));
        $client = Client::factory()->create();

        $this->get(route('clients.show', $client))
            ->assertOk()
            ->assertSee('data-confirm="¿Eliminar este cliente?"', false)
            ->assertSee('Marta Ruiz')
            ->assertSee(route('logout'), false);
    }

    public function test_login_form_keeps_the_email_and_hides_logout(): void
    {
        $this->get('/login')
            ->assertSee('autocomplete="current-password"', false)
            ->assertDontSee(route('logout'), false);

        $this->from('/login')->followingRedirects()
            ->post('/login', ['email' => 'nadie@example.com', 'password' => 'mala'])
            ->assertSee('Credenciales incorrectas.')
            ->assertSee('value="nadie@example.com"', false);
    }

    public function test_not_found_page_is_in_spanish(): void
    {
        $this->signIn();

        $this->get('/clients/999999')->assertNotFound()->assertSee('Página no encontrada');
    }
}
