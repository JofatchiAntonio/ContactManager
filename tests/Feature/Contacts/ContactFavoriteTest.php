<?php

namespace Tests\Feature\Contacts;

use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactFavoriteTest extends TestCase
{
    use RefreshDatabase;

    private function authHeaders(User $user): array
    {
        $token = auth('api')->login($user);

        return ['Authorization' => "Bearer {$token}"];
    }

    public function test_favorite_endpoints_require_authentication(): void
    {
        $contact = Contact::factory()->create();

        $this->patchJson("/api/contacts/{$contact->id}/favorite")->assertUnauthorized();
        $this->deleteJson("/api/contacts/{$contact->id}/favorite")->assertUnauthorized();
        $this->getJson('/api/contacts/favorites')->assertUnauthorized();

        $this->assertDatabaseHas('contacts', [
            'id' => $contact->id,
            'is_favorite' => false,
        ]);
    }

    public function test_user_can_mark_their_contact_as_favorite(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create([
            'name' => 'João Silva',
            'is_favorite' => false,
        ]);

        $this->patchJson("/api/contacts/{$contact->id}/favorite", [], $this->authHeaders($user))
            ->assertOk()
            ->assertJsonPath('message', 'Contacto adicionado aos favoritos.')
            ->assertJsonPath('is_favorite', true);

        $this->assertDatabaseHas('contacts', [
            'id' => $contact->id,
            'is_favorite' => true,
        ]);
    }

    public function test_marking_an_already_favorite_contact_is_idempotent(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create(['is_favorite' => true]);

        $this->patchJson("/api/contacts/{$contact->id}/favorite", [], $this->authHeaders($user))
            ->assertOk()
            ->assertJsonPath('is_favorite', true);

        $this->assertDatabaseHas('contacts', [
            'id' => $contact->id,
            'is_favorite' => true,
        ]);
    }

    public function test_user_can_remove_their_contact_from_favorites(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create(['is_favorite' => true]);

        $this->deleteJson("/api/contacts/{$contact->id}/favorite", [], $this->authHeaders($user))
            ->assertOk()
            ->assertJsonPath('message', 'Contacto removido dos favoritos.')
            ->assertJsonPath('is_favorite', false);

        $this->assertDatabaseHas('contacts', [
            'id' => $contact->id,
            'is_favorite' => false,
        ]);
    }

    public function test_removing_a_non_favorite_contact_is_idempotent(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create(['is_favorite' => false]);

        $this->deleteJson("/api/contacts/{$contact->id}/favorite", [], $this->authHeaders($user))
            ->assertOk()
            ->assertJsonPath('is_favorite', false);
    }

    public function test_user_cannot_mark_or_unmark_another_users_contact(): void
    {
        $contact = Contact::factory()->create(['is_favorite' => false]);
        $headers = $this->authHeaders(User::factory()->create());

        $this->patchJson("/api/contacts/{$contact->id}/favorite", [], $headers)
            ->assertNotFound()
            ->assertJsonPath('message', 'Recurso não encontrado.');

        $this->assertDatabaseHas('contacts', [
            'id' => $contact->id,
            'is_favorite' => false,
        ]);

        $contact->update(['is_favorite' => true]);

        $this->deleteJson("/api/contacts/{$contact->id}/favorite", [], $headers)
            ->assertNotFound();

        $this->assertDatabaseHas('contacts', [
            'id' => $contact->id,
            'is_favorite' => true,
        ]);
    }

    public function test_unknown_contact_returns_not_found(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $this->patchJson('/api/contacts/999999/favorite', [], $headers)->assertNotFound();
        $this->deleteJson('/api/contacts/999999/favorite', [], $headers)->assertNotFound();
    }

    public function test_user_can_list_only_their_favorite_contacts(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $first = Contact::factory()->for($user)->create(['name' => 'Ana', 'is_favorite' => true]);
        $second = Contact::factory()->for($user)->create(['name' => 'Bruno', 'is_favorite' => true]);
        Contact::factory()->for($user)->create(['name' => 'Não favorito', 'is_favorite' => false]);
        Contact::factory()->for($otherUser)->create(['name' => 'Favorito de outro', 'is_favorite' => true]);

        $this->getJson('/api/contacts/favorites', $this->authHeaders($user))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('data.1.id', $first->id);
    }

    public function test_favorites_list_is_empty_when_user_has_no_favorites(): void
    {
        $user = User::factory()->create();
        Contact::factory()->count(2)->for($user)->create(['is_favorite' => false]);

        $this->getJson('/api/contacts/favorites', $this->authHeaders($user))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
    }

    public function test_contact_marked_as_favorite_appears_in_the_favorites_list_and_disappears_when_removed(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create(['name' => 'João', 'is_favorite' => false]);
        $headers = $this->authHeaders($user);

        $this->patchJson("/api/contacts/{$contact->id}/favorite", [], $headers)->assertOk();

        $this->getJson('/api/contacts/favorites', $headers)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $contact->id);

        $this->deleteJson("/api/contacts/{$contact->id}/favorite", [], $headers)->assertOk();

        $this->getJson('/api/contacts/favorites', $headers)
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_favorites_list_supports_search_sorting_and_pagination(): void
    {
        $user = User::factory()->create();

        Contact::factory()->for($user)->create(['name' => 'João Silva', 'is_favorite' => true]);
        Contact::factory()->for($user)->create(['name' => 'João Costa', 'is_favorite' => true]);
        Contact::factory()->for($user)->create(['name' => 'João Pereira', 'is_favorite' => false]);
        Contact::factory()->for($user)->create(['name' => 'Maria', 'is_favorite' => true]);

        $response = $this->getJson(
            '/api/contacts/favorites?search=João&sort_by=name&sort_order=asc&per_page=1&page=1',
            $this->authHeaders($user),
        );

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.name', 'João Costa');

        $this->getJson(
            '/api/contacts/favorites?search=João&sort_by=name&sort_order=asc&per_page=1&page=2',
            $this->authHeaders($user),
        )->assertOk()
            ->assertJsonPath('data.0.name', 'João Silva');
    }

    public function test_favorites_route_is_not_treated_as_a_contact_id(): void
    {
        $user = User::factory()->create();
        Contact::factory()->for($user)->create(['is_favorite' => true]);

        $this->getJson('/api/contacts/favorites', $this->authHeaders($user))
            ->assertOk()
            ->assertJsonStructure(['data', 'links', 'meta']);
    }

    public function test_deleting_a_favorite_contact_removes_it_from_the_favorites_list(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create(['is_favorite' => true]);
        $headers = $this->authHeaders($user);

        $this->deleteJson("/api/contacts/{$contact->id}", [], $headers)->assertOk();

        $this->getJson('/api/contacts/favorites', $headers)
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }
}
