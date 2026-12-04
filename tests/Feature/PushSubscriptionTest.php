<?php

namespace Tests\Feature;

use App\Models\Motorista;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PushSubscriptionTest extends TestCase
{
    use DatabaseTransactions;

    private function payload(string $endpoint): array
    {
        return [
            'endpoint' => $endpoint,
            'keys' => [
                'auth' => 'test-auth-token',
                'p256dh' => 'test-p256dh-key',
            ],
        ];
    }

    private function setUpMotoristaRole(): void
    {
        Role::firstOrCreate(['name' => 'motorista', 'guard_name' => 'web']);
    }

    public function test_me_push_subscribe_guarda_contra_user(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $endpoint = 'https://fcm.googleapis.com/test/'.fake()->uuid();

        $response = $this->postJson('/api/me/push-subscribe', $this->payload($endpoint));

        $response->assertStatus(200);

        $this->assertDatabaseHas('push_subscriptions', [
            'subscribable_type' => User::class,
            'subscribable_id' => $user->id,
            'endpoint' => $endpoint,
        ]);
    }

    public function test_motoristas_me_push_subscribe_guarda_contra_motorista(): void
    {
        $this->setUpMotoristaRole();

        $user = User::factory()->create();
        $user->assignRole('motorista');
        $motorista = Motorista::factory()->withUser($user->id)->create();

        Sanctum::actingAs($user);

        $endpoint = 'https://fcm.googleapis.com/test/'.fake()->uuid();

        $response = $this->postJson('/api/motoristas/me/push-subscribe', $this->payload($endpoint));

        $response->assertStatus(200);

        $this->assertDatabaseHas('push_subscriptions', [
            'subscribable_type' => Motorista::class,
            'subscribable_id' => $motorista->id,
            'endpoint' => $endpoint,
        ]);
    }

    public function test_post_a_unsubscribe_devuelve_405(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $endpoint = 'https://fcm.googleapis.com/test/'.fake()->uuid();

        $response = $this->postJson('/api/me/push-unsubscribe', $this->payload($endpoint));

        $response->assertStatus(405);
    }

    public function test_delete_unsubscribe_elimina_la_suscripcion(): void
    {
        $user = User::factory()->create();
        $endpoint = 'https://fcm.googleapis.com/test/'.fake()->uuid();

        $user->updatePushSubscription($endpoint, 'p256dh', 'auth');

        $this->assertDatabaseHas('push_subscriptions', [
            'subscribable_type' => User::class,
            'subscribable_id' => $user->id,
            'endpoint' => $endpoint,
        ]);

        Sanctum::actingAs($user);

        $response = $this->deleteJson('/api/me/push-unsubscribe', ['endpoint' => $endpoint]);

        $response->assertStatus(200);

        $this->assertDatabaseMissing('push_subscriptions', [
            'subscribable_type' => User::class,
            'subscribable_id' => $user->id,
            'endpoint' => $endpoint,
        ]);
    }
}
