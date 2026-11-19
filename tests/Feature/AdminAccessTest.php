<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('testing', DB::connection()->getDatabaseName(), 'Tests mogen alleen de afzonderlijke testing-database wijzigen.');
    }

    #[DataProvider('accessMarkers')]
    public function test_admin_permission_requires_the_exact_administrator_marker(?string $marker, bool $allowed): void
    {
        $user = User::factory()->make(['marker' => $marker]);

        $result = Gate::forUser($user)->allows('access-admin');

        $this->assertSame($allowed, $result);
    }

    /** @return array<string, array{?string, bool}> */
    public static function accessMarkers(): array
    {
        return [
            'administrator' => ['administrator', true],
            'no marker' => [null, false],
            'empty marker' => ['', false],
            'another marker' => ['editor', false],
            'different case' => ['Administrator', false],
            'extra whitespace' => ['administrator ', false],
        ];
    }

    public function test_administrators_can_open_the_admin_start_page(): void
    {
        $user = User::factory()->create(['marker' => 'administrator']);

        $response = $this->actingAs($user)->get(route('admin.index'));

        $response->assertOk()->assertViewIs('admin.index')
            ->assertSeeText('Welkom in het beheer van WWTransit.');
    }

    public function test_users_without_admin_permission_cannot_open_the_admin_start_page(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('admin.index'));

        $response->assertForbidden();
    }

    public function test_guests_cannot_open_the_admin_start_page(): void
    {
        $response = $this->get(route('admin.index'));

        $response->assertForbidden();
    }

    public function test_administrators_see_the_admin_navigation_link(): void
    {
        $user = User::factory()->create(['marker' => 'administrator']);

        $response = $this->actingAs($user)->get(route('home'));

        $response->assertOk()->assertSee('href="'.route('admin.index').'"', false);
    }

    public function test_users_without_admin_permission_do_not_see_the_admin_navigation_link(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('home'));

        $response->assertOk()->assertDontSee('href="'.route('admin.index').'"', false);
    }

    public function test_guests_do_not_see_the_admin_navigation_link(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk()->assertDontSee('href="'.route('admin.index').'"', false);
    }
}
