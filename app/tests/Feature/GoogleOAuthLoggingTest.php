<?php

namespace Tests\Feature;

use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Mockery;
use Tests\TestCase;

class GoogleOAuthLoggingTest extends TestCase
{
    public function test_invalid_state_stays_local_with_safe_diagnostics(): void
    {
        $provider = Mockery::mock();
        $provider->shouldReceive('user')->once()->andThrow(new InvalidStateException);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
        $logger = Mockery::mock();
        Log::shouldReceive('channel')->once()->with('single')->andReturn($logger);
        $logger->shouldReceive('info')->once()->with('Invalid Google OAuth state.', Mockery::on(
            fn (array $context) => $context['has_session_state'] === true
                && $context['state_matches'] === false
                && $context['has_code'] === true
                && $context['login_age_seconds'] >= 0
                && ! str_contains(json_encode($context), 'secret')
        ));

        $this->withSession(['state' => 'secret-original', 'google_oauth_started_at' => time()])
            ->get('/auth/google/callback?code=secret-code&state=secret-forged')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');
    }

    public function test_unexpected_failures_reach_the_default_logging_stack_without_secrets(): void
    {
        $provider = Mockery::mock();
        $provider->shouldReceive('user')->once()->andThrow(new \RuntimeException('secret'));
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
        Log::shouldReceive('error')->once()->with('Google OAuth unexpected failure.', Mockery::on(
            fn (array $context) => $context['exception_class'] === \RuntimeException::class
                && isset($context['exception_file'], $context['exception_line'])
                && ! str_contains(json_encode($context), 'secret')
        ));
        $this->get('/auth/google/callback?code=secret-code&state=secret-state')
            ->assertRedirect(route('login'))->assertSessionHasErrors('google');
    }

    public function test_expired_codes_are_local_and_configuration_errors_are_reported(): void
    {
        $provider = Mockery::mock();
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
        $logger = Mockery::mock();
        Log::shouldReceive('channel')->once()->with('single')->andReturn($logger);
        $logger->shouldReceive('info')->once()->with(
            'Google OAuth code expired or was rejected.',
            Mockery::on(fn (array $context) => $context['provider_error'] === 'invalid_grant')
        );
        Log::shouldReceive('error')->once()->with(
            'Google OAuth token request failed.',
            Mockery::on(fn (array $context) => $context['provider_error'] === 'invalid_client'
                && $context['status'] === 400 && ! str_contains(json_encode($context), 'secret'))
        );

        foreach (['invalid_grant', 'invalid_client'] as $error) {
            $exception = RequestException::create(
                new Request('POST', 'https://example.test'),
                new Response(400, [], json_encode(['error' => $error, 'error_description' => 'secret']))
            );
            $provider->shouldReceive('user')->once()->andThrow($exception)->ordered();
            $this->get('/auth/google/callback?code=secret-code&state=secret-state')
                ->assertRedirect(route('login'))->assertSessionHasErrors('google');
        }
    }
}
