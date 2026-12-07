<?php

namespace Tests\Feature\Http\Middleware;

use App\Enums\UserStatus;
use App\Http\Middleware\EnsureUserIsActive;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\TransientToken;
use Tests\TestCase;

class EnsureUserIsActiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_passes_the_request_when_there_is_no_authenticated_user(): void
    {
        $request = Request::create('/public');
        $request->setUserResolver(fn () => null);
        $expectedResponse = new Response('continued');

        $response = app(EnsureUserIsActive::class)->handle(
            $request,
            fn () => $expectedResponse
        );

        $this->assertSame($expectedResponse, $response);
    }

    public function test_it_passes_the_request_for_an_active_user(): void
    {
        $user = User::factory()->create(['status' => UserStatus::ACTIVE]);
        $token = $user->createToken('active-user')->accessToken;
        $user->withAccessToken($token);
        $request = Request::create('/protected');
        $request->setUserResolver(fn () => $user);
        $expectedResponse = new Response('continued');

        $response = app(EnsureUserIsActive::class)->handle(
            $request,
            fn () => $expectedResponse
        );

        $this->assertSame($expectedResponse, $response);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $token->id]);
    }

    public function test_it_rejects_a_suspended_user_and_revokes_their_personal_access_token(): void
    {
        $user = User::factory()->create(['status' => UserStatus::SUSPENDED]);
        $createdToken = $user->createToken('suspended');
        $token = $createdToken->accessToken;
        $user->withAccessToken($token);
        $request = Request::create('/protected');
        $request->setUserResolver(fn () => $user);

        try {
            app(EnsureUserIsActive::class)->handle($request, fn () => new Response('continued'));
            $this->fail('A suspended user was allowed through the middleware.');
        } catch (AuthorizationException $exception) {
            $this->assertSame(
                'You do not have permission to access this resource.',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->id]);
    }

    public function test_it_rejects_a_suspended_session_user_without_deleting_unrelated_tokens(): void
    {
        $user = User::factory()->create(['status' => UserStatus::SUSPENDED]);
        $token = $user->createToken('not-current-session-token');
        $user->withAccessToken(new TransientToken);
        $request = Request::create('/protected');
        $request->setUserResolver(fn () => $user);

        try {
            app(EnsureUserIsActive::class)->handle($request, fn () => new Response('continued'));
            $this->fail('A suspended session user was allowed through the middleware.');
        } catch (AuthorizationException $exception) {
            $this->assertSame(
                'You do not have permission to access this resource.',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $token->accessToken->id,
        ]);
    }
}
