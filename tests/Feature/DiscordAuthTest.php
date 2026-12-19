<?php

namespace Tests\Feature;

use App\Models\User;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

class DiscordAuthTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('testing', DB::connection()->getDatabaseName(), 'Tests mogen alleen de afzonderlijke testing-database wijzigen.');
    }

    public function test_redirect_requests_only_identity_and_stores_oauth_state(): void
    {
        config(['services.discord.client_id' => 'test-client', 'services.discord.client_secret' => 'test-secret', 'services.discord.redirect' => 'http://localhost/auth/discord/callback']);

        $response = $this->get(route('auth.discord.redirect'));

        $response->assertRedirect();
        $url = parse_url($response->headers->get('Location'));
        parse_str($url['query'], $parameters);
        $this->assertSame('discord.com', $url['host']);
        $this->assertSame('identify', $parameters['scope']);
        $this->assertSame('test-client', $parameters['client_id']);
        $response->assertSessionHas('state', $parameters['state']);
    }

    public function test_discord_login_is_limited_per_minute(): void
    {
        config(['services.discord.client_id' => 'test-client', 'services.discord.redirect' => 'http://localhost/auth/discord/callback']);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->get(route('auth.discord.redirect'))->assertRedirect();
        }

        $this->get(route('auth.discord.redirect'))->assertTooManyRequests();
        $this->travel(61)->seconds();
        $this->get(route('auth.discord.redirect'))->assertRedirect();
    }

    public function test_first_login_creates_a_user_without_email_or_password_and_starts_a_new_session(): void
    {
        Socialite::fake('discord', SocialiteUser::fake([
            'id' => '123456789', 'name' => 'reiziger',
            'avatar' => 'https://cdn.discordapp.com/avatars/123456789/avatar.jpg',
            'email' => 'should-not-be-stored@example.com',
        ]));
        $this->withSession(['existing_value' => 'preserved']);
        $previousSessionId = session()->getId();

        $response = $this->get(route('auth.discord.callback'));

        $response->assertRedirect(route('home'))->assertSessionHas('existing_value', 'preserved');
        $this->assertNotSame($previousSessionId, session()->getId());
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('users', [
            'discord_id' => '123456789', 'name' => 'reiziger',
            'avatar_url' => 'https://cdn.discordapp.com/avatars/123456789/avatar.jpg',
            'email' => null, 'password' => null,
        ]);
        $this->assertAuthenticatedAs(User::where('discord_id', '123456789')->firstOrFail());
    }

    public function test_returning_user_keeps_the_same_account_and_updates_name_and_removed_avatar(): void
    {
        $user = User::factory()->create([
            'discord_id' => '123456789', 'name' => 'oude naam',
            'avatar_url' => 'https://cdn.discordapp.com/old.jpg',
        ]);
        Socialite::fake('discord', SocialiteUser::fake([
            'id' => '123456789', 'name' => 'nieuwe naam', 'avatar' => null,
        ]));

        $response = $this->get(route('auth.discord.callback'));

        $response->assertRedirect(route('home'));
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('users', [
            'id' => $user->id, 'name' => 'nieuwe naam', 'avatar_url' => null,
            'email' => $user->email,
        ]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_different_discord_accounts_with_the_same_name_remain_separate(): void
    {
        User::factory()->create(['discord_id' => '111', 'name' => 'reiziger']);
        Socialite::fake('discord', SocialiteUser::fake(['id' => '222', 'name' => 'reiziger']));

        $response = $this->get(route('auth.discord.callback'));

        $response->assertRedirect(route('home'));
        $this->assertDatabaseCount('users', 2);
        $this->assertAuthenticatedAs(User::where('discord_id', '222')->firstOrFail());
    }

    public function test_denied_consent_clears_state_without_creating_a_user(): void
    {
        $response = $this->withSession(['state' => 'pending'])
            ->get(route('auth.discord.callback', ['error' => 'access_denied']));

        $response->assertBadRequest()->assertSeeText('De aanmelding via Discord is geannuleerd of geweigerd.')
            ->assertSessionMissing('state');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_invalid_oauth_state_is_rejected_without_creating_a_user(): void
    {
        config(['services.discord.client_id' => 'test-client', 'services.discord.client_secret' => 'test-secret', 'services.discord.redirect' => 'http://localhost/auth/discord/callback']);

        $response = $this->withSession(['state' => 'expected'])
            ->get(route('auth.discord.callback', ['state' => 'forged', 'code' => 'fake-code']));

        $response->assertBadRequest()->assertSeeText('De aanmelding is verlopen of ongeldig.');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_discord_connection_failure_does_not_create_or_authenticate_a_user(): void
    {
        Socialite::fake('discord', function (): never {
            throw new ConnectException('Unavailable', new Request('GET', 'https://discord.com/api/users/@me'));
        });

        $response = $this->get(route('auth.discord.callback'));

        $response->assertStatus(502)->assertSeeText('De aanmelding via Discord kon niet worden voltooid.');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_home_shows_an_escaped_username_and_a_logout_form_for_authenticated_users(): void
    {
        $user = User::factory()->create(['name' => '<script>alert(1)</script>']);

        $response = $this->actingAs($user)->get(route('home'));

        $response->assertOk()->assertSee($user->name)
            ->assertDontSee($user->name, false)->assertSee('Uitloggen')
            ->assertSee(route('logout'))->assertDontSee('Verbinden met Discord')
            ->assertDontSee('Verbind met Discord');
    }

    public function test_guests_see_the_discord_login_button(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk()->assertSee('Verbinden met Discord')->assertDontSee('Uitloggen');
    }

    public function test_logout_ends_authentication_and_clears_session_data(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->withSession(['private_value' => 'remove', '_token' => 'old-token']);

        $response = $this->post(route('logout'));

        $response->assertRedirect(route('home'))->assertSessionMissing('private_value');
        $this->assertGuest();
        $this->assertNotSame('old-token', session()->token());
        $this->assertModelExists($user);
    }

    public function test_a_get_request_cannot_log_out_a_user(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('logout'));

        $response->assertMethodNotAllowed();
        $this->assertAuthenticatedAs($user);
    }
}
