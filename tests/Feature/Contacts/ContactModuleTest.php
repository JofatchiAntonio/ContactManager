<?php

namespace Tests\Feature\Contacts;

use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactModuleTest extends TestCase
{
    use RefreshDatabase;

    private function authHeaders(User $user): array
    {
        $token = auth('api')->login($user);

        return ['Authorization' => "Bearer {$token}"];
    }

    public function test_contacts_endpoints_require_authentication(): void
    {
        $contact = Contact::factory()->create();

        $this->getJson('/api/contacts')->assertUnauthorized();
        $this->postJson('/api/contacts', ['name' => 'Test'])->assertUnauthorized();
        $this->getJson("/api/contacts/{$contact->id}")->assertUnauthorized();
        $this->putJson("/api/contacts/{$contact->id}", ['name' => 'Test'])->assertUnauthorized();
        $this->deleteJson("/api/contacts/{$contact->id}")->assertUnauthorized();

        $this->assertDatabaseHas('contacts', ['id' => $contact->id]);
    }

    public function test_user_can_create_a_contact(): void
    {
        $user = User::factory()->create();

        $response = $this->postJson('/api/contacts', [
            'name' => 'Ana Silva',
            'email' => 'ana@example.com',
            'phone' => '912 345 678',
            'company' => 'Acme Lda',
            'notes' => 'Cliente importante',
        ], $this->authHeaders($user));

        $response->assertCreated()
            ->assertJsonStructure([
                'message',
                'data' => ['id', 'name', 'email', 'phone', 'company', 'notes', 'created_at', 'updated_at'],
            ])
            ->assertJsonPath('data.name', 'Ana Silva')
            ->assertJsonPath('data.email', 'ana@example.com');

        $this->assertDatabaseHas('contacts', [
            'id' => $response->json('data.id'),
            'user_id' => $user->id,
            'name' => 'Ana Silva',
        ]);
    }

    public function test_contact_can_be_created_with_only_a_name(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/contacts', ['name' => 'Bruno Costa'], $this->authHeaders($user))
            ->assertCreated()
            ->assertJsonPath('data.name', 'Bruno Costa')
            ->assertJsonPath('data.email', null);
    }

    public function test_create_contact_validates_input(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/contacts', [], $this->authHeaders($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        $this->postJson('/api/contacts', [
            'name' => 'Ana',
            'email' => 'not-an-email',
        ], $this->authHeaders($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_user_only_lists_their_own_contacts(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $first = Contact::factory()->for($user)->create(['name' => 'Primeiro']);
        $second = Contact::factory()->for($user)->create(['name' => 'Segundo']);
        Contact::factory()->for($otherUser)->create(['name' => 'Outro Utilizador']);

        $response = $this->getJson('/api/contacts', $this->authHeaders($user));

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure([
                'data' => [['id', 'name', 'email', 'phone', 'company', 'notes']],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('data.1.id', $first->id);

        $this->assertNotContains('Outro Utilizador', array_column($response->json('data'), 'name'));
    }

    public function test_user_can_view_a_single_contact(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create(['name' => 'Ana Silva']);

        $this->getJson("/api/contacts/{$contact->id}", $this->authHeaders($user))
            ->assertOk()
            ->assertJsonPath('data.id', $contact->id)
            ->assertJsonPath('data.name', 'Ana Silva');
    }

    public function test_user_cannot_view_or_touch_another_users_contact(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->create();

        $headers = $this->authHeaders($user);

        $this->getJson("/api/contacts/{$contact->id}", $headers)
            ->assertNotFound()
            ->assertJsonPath('message', 'Recurso não encontrado.');

        $this->putJson("/api/contacts/{$contact->id}", ['name' => 'Hacked'], $headers)
            ->assertNotFound();

        $this->deleteJson("/api/contacts/{$contact->id}", [], $headers)
            ->assertNotFound();

        $this->assertDatabaseHas('contacts', ['id' => $contact->id]);
    }

    public function test_unknown_contact_returns_not_found(): void
    {
        $user = User::factory()->create();

        $this->getJson('/api/contacts/999999', $this->authHeaders($user))
            ->assertNotFound()
            ->assertJsonPath('message', 'Recurso não encontrado.');

        $this->getJson('/api/contacts/abc', $this->authHeaders($user))
            ->assertNotFound();
    }

    public function test_user_can_update_a_contact(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create([
            'name' => 'Ana Silva',
            'email' => 'ana@example.com',
            'phone' => '912 345 678',
            'company' => 'Acme Lda',
            'notes' => 'Nota antiga',
        ]);

        $headers = $this->authHeaders($user);

        // Full update with PUT.
        $this->putJson("/api/contacts/{$contact->id}", [
            'name' => 'Ana Santos',
            'email' => 'ana.santos@example.com',
            'phone' => '933 111 222',
            'company' => 'Nova Empresa',
            'notes' => 'Nota nova',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('data.name', 'Ana Santos')
            ->assertJsonPath('data.email', 'ana.santos@example.com')
            ->assertJsonPath('data.company', 'Nova Empresa');

        // Partial update with PATCH.
        $this->patchJson("/api/contacts/{$contact->id}", ['name' => 'Ana S.'], $headers)
            ->assertOk()
            ->assertJsonPath('data.name', 'Ana S.')
            ->assertJsonPath('data.company', 'Nova Empresa');

        // Nullable fields can be cleared.
        $this->patchJson("/api/contacts/{$contact->id}", ['email' => null, 'notes' => null], $headers)
            ->assertOk()
            ->assertJsonPath('data.email', null)
            ->assertJsonPath('data.notes', null);
    }

    public function test_update_contact_validates_input(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $headers = $this->authHeaders($user);

        $this->putJson("/api/contacts/{$contact->id}", ['name' => ''], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        $this->putJson("/api/contacts/{$contact->id}", ['email' => 'invalid'], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_user_can_delete_a_contact(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $headers = $this->authHeaders($user);

        $this->deleteJson("/api/contacts/{$contact->id}", [], $headers)
            ->assertOk()
            ->assertJsonPath('message', 'Contacto eliminado com sucesso.');

        // Soft delete: the row is kept with deleted_at filled.
        $this->assertSoftDeleted('contacts', ['id' => $contact->id]);
        $this->assertNotNull(Contact::withTrashed()->find($contact->id)->deleted_at);

        $this->getJson("/api/contacts/{$contact->id}", $headers)->assertNotFound();
    }
}
