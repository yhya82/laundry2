<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 5: basic browser security headers on every page, signed in or not.
 */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_send_the_security_headers(): void
    {
        $this->seed(PermissionsAndRolesSeeder::class);
        $admin = User::factory()->create();
        $admin->syncRoles(['Admin']);

        foreach ([$this->get('/login'), $this->actingAs($admin)->get('/dashboard')] as $response) {
            $response->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

            $csp = $response->headers->get('Content-Security-Policy');
            $this->assertStringContainsString("frame-ancestors 'self'", $csp);
            $this->assertStringContainsString("object-src 'none'", $csp);
            // No script policy: Alpine/Livewire need eval and inline scripts.
            $this->assertStringNotContainsString('script-src', $csp);
        }
    }
}
