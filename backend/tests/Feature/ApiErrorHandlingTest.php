<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class ApiErrorHandlingTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_validation_errors_use_french_when_french_is_configured(): void
    {
        config(['app.locale' => 'fr']);
        Sanctum::actingAs(User::factory()->create(['role' => 'client']));

        $this->postJson('/api/reservations', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.room_id.0', 'Le champ chambre est obligatoire.');
    }

    public function test_unexpected_api_errors_return_generic_text_and_log_safe_context(): void
    {
        config(['app.debug' => true]);
        Log::spy();
        Route::get('/api/test/unexpected-error', static function () {
            throw new RuntimeException('SQLSTATE secret-value /srv/private/trace.php');
        });

        $this->getJson('/api/test/unexpected-error')
            ->assertInternalServerError()
            ->assertJsonPath('message', 'Une erreur est survenue. Veuillez réessayer.')
            ->assertDontSee('SQLSTATE')
            ->assertDontSee('secret-value')
            ->assertDontSee('/srv/private');

        Log::shouldHaveReceived('error')->withArgs(
            static fn (string $message, array $context): bool =>
                $message === 'Unhandled API exception.'
                && $context['exception_class'] === RuntimeException::class
                && $context['source_file'] === 'ApiErrorHandlingTest.php'
                && is_int($context['source_line'])
                && $context['route'] === 'api/test/unexpected-error'
                && $context['method'] === 'GET'
        );
    }

    public function test_api_not_found_error_is_a_safe_french_response(): void
    {
        $this->getJson('/api/hotels/999999')
            ->assertNotFound()
            ->assertJsonPath('message', 'La ressource demandée est introuvable.');
    }
}
