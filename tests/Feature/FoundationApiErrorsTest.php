<?php

namespace Tests\Feature;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

#[Group('foundation')]
class FoundationApiErrorsTest extends TestCase
{
    /**
     * `/api/v1/public/listings` previously stood in as an unrouted path; it is
     * now M06 Search's real endpoint, so an unimplemented module path is used
     * to exercise 404 handling instead.
     */
    #[TestWith(['/api/v1/public/investment-projects', 404, 'NOT_FOUND'])]
    #[TestWith(['/api/v1/mobile/profile', 401, 'UNAUTHENTICATED'])]
    #[TestWith(['/api/v1/admin/staff', 401, 'UNAUTHENTICATED'])]
    #[TestWith(['/api/v1/office/listings', 404, 'NOT_FOUND'])]
    #[TestWith(['/api/v2/health', 404, 'NOT_FOUND'])]
    public function test_returns_the_expected_json_error_for_public_and_protected_routes(string $path, int $status, string $code): void
    {
        $requestId = '6a54a72e-845b-4e90-880a-d9bd4b275441';

        $response = $this->get($path, ['Accept' => 'text/html', 'X-Request-ID' => $requestId]);

        $response->assertStatus($status)
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeader('X-Request-ID', $requestId)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', $code)
            ->assertJsonPath('error.request_id', $requestId)
            ->assertExactJsonStructure(['success', 'error' => ['code', 'message', 'details', 'request_id']]);
        $this->assertIsObject(json_decode($response->getContent())->error->details);
    }

    public function test_returns_405_and_allow_header_for_unsupported_health_method(): void
    {
        $response = $this->postJson('/api/v1/health');

        $response->assertMethodNotAllowed()
            ->assertHeaderContains('Allow', 'GET')
            ->assertJsonPath('error.code', 'METHOD_NOT_ALLOWED');
    }

    public function test_returns_422_with_field_errors_for_validation_failure(): void
    {
        Route::post('/api/v1/_test/validation', function (Request $request): void {
            $request->validate(['phone' => ['required', 'string']]);
        });

        $response = $this->postJson('/api/v1/_test/validation', []);

        $response->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.message', 'Validation failed')
            ->assertJsonPath('error.details.phone.0', 'The phone field is required.');
    }

    public function test_returns_401_json_without_redirect_for_authentication_failure(): void
    {
        Route::get('/api/v1/_test/authentication', function (): never {
            throw new AuthenticationException;
        });

        $response = $this->get('/api/v1/_test/authentication', ['Accept' => 'text/html']);

        $response->assertUnauthorized()
            ->assertHeaderMissing('Location')
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    #[TestWith([400, 'BAD_REQUEST'])]
    #[TestWith([403, 'FORBIDDEN'])]
    #[TestWith([419, 'CSRF_TOKEN_MISMATCH'])]
    #[TestWith([429, 'RATE_LIMITED'])]
    #[TestWith([503, 'SERVICE_UNAVAILABLE'])]
    #[TestWith([409, 'HTTP_ERROR'])]
    public function test_returns_consistent_error_codes_for_http_exceptions(int $status, string $code): void
    {
        Route::get('/api/v1/_test/http-error', function () use ($status): never {
            throw new HttpException($status, 'sensitive internal exception message', null, ['Retry-After' => '60']);
        });

        $response = $this->getJson('/api/v1/_test/http-error');

        $response->assertStatus($status)
            ->assertHeader('Retry-After', '60')
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', $code)
            ->assertDontSee('sensitive internal exception message');
    }

    public function test_returns_500_without_exception_details_even_in_debug_mode(): void
    {
        config(['app.debug' => true]);
        Exceptions::fake();
        Route::get('/api/v1/_test/server-error', function (): never {
            throw new RuntimeException('secret-password-token-and-database-path');
        });
        $requestId = '6a54a72e-845b-4e90-880a-d9bd4b275441';

        $response = $this->getJson('/api/v1/_test/server-error', ['X-Request-ID' => $requestId]);

        $response->assertInternalServerError()
            ->assertHeader('X-Request-ID', $requestId)
            ->assertJsonPath('error.code', 'INTERNAL_ERROR')
            ->assertJsonPath('error.request_id', $requestId)
            ->assertExactJsonStructure(['success', 'error' => ['code', 'message', 'details', 'request_id']])
            ->assertDontSee('secret-password-token-and-database-path')
            ->assertDontSee('RuntimeException');
        Exceptions::assertReported(RuntimeException::class);
    }
}
