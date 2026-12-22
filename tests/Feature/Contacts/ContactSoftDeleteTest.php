<?php

namespace Tests\Feature\Contacts;

use App\Models\Address;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Phone;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactSoftDeleteTest extends TestCase
{
    use RefreshDatabase;

    private function authHeaders(User $user): array
    {
        $token = auth('api')->login($user);

        return ['Authorization' => "Bearer {$token}"];
    }

    public function test_soft_delete_endpoints_require_authentication(): void
    {
        $contact = Contact::factory()->create();
        $contact->delete();

        $this->getJson('/api/contacts/trash')->assertUnauthorized();
        $this->patchJson("/api/contacts/{$contact->id}/restore")->assertUnauthorized();
        $this->deleteJson("/api/contacts/{$contact->id}/force-delete")->assertUnauthorized();

        $this->assertSoftDeleted('contacts', ['id' => $contact->id]);
    }

    public function test_deleting_a_contact_soft_deletes_it_and_hides_it_from_regular_endpoints(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create([
            'name' => 'João Silva',
            'is_favorite' => true,
        ]);
        $headers = $this->authHeaders($user);

        $this->deleteJson("/api/contacts/{$contact->id}", [], $headers)
            ->assertOk()
            ->assertJsonPath('message', 'Contacto eliminado com sucesso.');

        // The row is kept, with deleted_at filled.
        $trashed = Contact::withTrashed()->find($contact->id);
        $this->assertNotNull($trashed);
        $this->assertNotNull($trashed->deleted_at);
        $this->assertTrue($trashed->is_favorite);

        // Hidden from every regular endpoint.
        $this->getJson("/api/contacts/{$contact->id}", $headers)->assertNotFound();
        $this->putJson("/api/contacts/{$contact->id}", ['name' => 'Outro'], $headers)->assertNotFound();
        $this->getJson('/api/contacts', $headers)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/contacts?search=João', $headers)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/contacts/favorites', $headers)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_deleting_an_already_trashed_contact_returns_not_found(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $headers = $this->authHeaders($user);

        $this->deleteJson("/api/contacts/{$contact->id}", [], $headers)->assertOk();
        $this->deleteJson("/api/contacts/{$contact->id}", [], $headers)->assertNotFound();

        $this->assertSoftDeleted('contacts', ['id' => $contact->id]);
    }

    public function test_trash_lists_only_the_authenticated_users_soft_deleted_contacts(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $first = Contact::factory()->for($user)->create(['name' => 'João']);
        $first->delete();

        $second = Contact::factory()->for($user)->create(['name' => 'Maria']);
        $second->delete();

        // Active contact of the user: not in trash.
        Contact::factory()->for($user)->create(['name' => 'Ativo']);

        // Trashed contact of another user: not in trash.
        Contact::factory()->for($otherUser)->create(['name' => 'Outro'])->delete();

        $this->getJson('/api/contacts/trash', $this->authHeaders($user))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure([
                'data' => [[
                    'id', 'name', 'email', 'phone', 'company', 'notes',
                    'is_favorite', 'created_at', 'updated_at', 'deleted_at',
                ]],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('data.1.id', $first->id)
            ->assertJsonPath('data.0.deleted_at', $second->deleted_at->toIso8601String());
    }

    public function test_trash_is_empty_when_there_are_no_deleted_contacts(): void
    {
        $user = User::factory()->create();
        Contact::factory()->for($user)->create();

        $this->getJson('/api/contacts/trash', $this->authHeaders($user))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
    }

    public function test_trash_supports_search_sorting_and_pagination(): void
    {
        $user = User::factory()->create();

        Contact::factory()->for($user)->create(['name' => 'João Silva'])->delete();
        Contact::factory()->for($user)->create(['name' => 'João Costa'])->delete();
        Contact::factory()->for($user)->create(['name' => 'Maria'])->delete();
        Contact::factory()->for($user)->create(['name' => 'João Ativo']);

        $headers = $this->authHeaders($user);

        $this->getJson('/api/contacts/trash?search=João&sort_by=name&sort_order=asc&per_page=1&page=1', $headers)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.name', 'João Costa');

        $this->getJson('/api/contacts/trash?search=João&sort_by=name&sort_order=asc&per_page=1&page=2', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.name', 'João Silva');
    }

    public function test_user_can_restore_a_soft_deleted_contact(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create(['name' => 'João Silva']);
        $headers = $this->authHeaders($user);

        $this->deleteJson("/api/contacts/{$contact->id}", [], $headers)->assertOk();

        $this->patchJson("/api/contacts/{$contact->id}/restore", [], $headers)
            ->assertOk()
            ->assertJsonPath('message', 'Contacto restaurado com sucesso.')
            ->assertJsonPath('data.id', $contact->id)
            ->assertJsonPath('data.name', 'João Silva')
            ->assertJsonPath('data.deleted_at', null);

        $this->assertNotSoftDeleted('contacts', ['id' => $contact->id]);

        // Back in the regular list and no longer in the trash.
        $this->getJson("/api/contacts/{$contact->id}", $headers)
            ->assertOk()
            ->assertJsonPath('data.deleted_at', null);

        $this->getJson('/api/contacts', $headers)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $contact->id);

        $this->getJson('/api/contacts/trash', $headers)
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_restoring_phone_address_and_categories_visibility_after_restore(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $phone = Phone::factory()->for($contact)->create(['phone_number' => '912 345 678']);
        $address = Address::factory()->for($contact)->create(['city' => 'Luanda']);
        $category = Category::factory()->for($user)->create(['name' => 'Família']);
        $category->contacts()->attach($contact);
        $headers = $this->authHeaders($user);

        $this->deleteJson("/api/contacts/{$contact->id}", [], $headers)->assertOk();

        // While trashed, the contact's related resources are not accessible.
        $this->getJson("/api/phones/{$phone->id}", $headers)->assertNotFound();
        $this->getJson("/api/addresses/{$address->id}", $headers)->assertNotFound();
        $this->postJson("/api/contacts/{$contact->id}/phones", ['phone_number' => '933 000 000'], $headers)->assertNotFound();
        $this->getJson("/api/contacts/{$contact->id}/addresses", $headers)->assertNotFound();
        $this->postJson("/api/contacts/{$contact->id}/categories", ['category_id' => $category->id], $headers)->assertNotFound();
        $this->getJson("/api/categories/{$category->id}/contacts", $headers)->assertOk()->assertJsonCount(0, 'data');

        $this->patchJson("/api/contacts/{$contact->id}/restore", [], $headers)->assertOk();

        // After restoring, everything is accessible again.
        $this->getJson("/api/phones/{$phone->id}", $headers)->assertOk();
        $this->getJson("/api/addresses/{$address->id}", $headers)->assertOk();
        $this->getJson("/api/contacts/{$contact->id}/phones", $headers)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/contacts/{$contact->id}/addresses", $headers)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/categories/{$category->id}/contacts", $headers)->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_restore_only_works_for_trashed_contacts_of_the_authenticated_user(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $headers = $this->authHeaders($user);

        // Active contact cannot be restored.
        $active = Contact::factory()->for($user)->create();
        $this->patchJson("/api/contacts/{$active->id}/restore", [], $headers)->assertNotFound();

        // Another user's trashed contact cannot be restored.
        $otherTrashed = Contact::factory()->for($otherUser)->create();
        $otherTrashed->delete();
        $this->patchJson("/api/contacts/{$otherTrashed->id}/restore", [], $headers)->assertNotFound();
        $this->assertSoftDeleted('contacts', ['id' => $otherTrashed->id]);

        // Unknown contact.
        $this->patchJson('/api/contacts/999999/restore', [], $headers)->assertNotFound();
    }

    public function test_user_can_permanently_delete_a_trashed_contact(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $phone = Phone::factory()->for($contact)->create();
        $address = Address::factory()->for($contact)->create();
        $category = Category::factory()->for($user)->create();
        $category->contacts()->attach($contact);
        $headers = $this->authHeaders($user);

        $this->deleteJson("/api/contacts/{$contact->id}", [], $headers)->assertOk();
        $this->assertSoftDeleted('contacts', ['id' => $contact->id]);

        $this->deleteJson("/api/contacts/{$contact->id}/force-delete", [], $headers)
            ->assertOk()
            ->assertJsonPath('message', 'Contacto eliminado definitivamente com sucesso.');

        // Gone from the database, including related rows (cascade).
        $this->assertDatabaseMissing('contacts', ['id' => $contact->id]);
        $this->assertNull(Contact::withTrashed()->find($contact->id));
        $this->assertDatabaseMissing('phones', ['id' => $phone->id]);
        $this->assertDatabaseMissing('addresses', ['id' => $address->id]);
        $this->assertDatabaseMissing('category_contact', ['contact_id' => $contact->id]);
        $this->assertDatabaseHas('categories', ['id' => $category->id]);

        $this->getJson('/api/contacts/trash', $headers)->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson("/api/contacts/{$contact->id}/restore", [], $headers)->assertNotFound();
    }

    public function test_force_delete_only_works_for_trashed_contacts_of_the_authenticated_user(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $headers = $this->authHeaders($user);

        // An active contact cannot be force deleted.
        $active = Contact::factory()->for($user)->create();
        $this->deleteJson("/api/contacts/{$active->id}/force-delete", [], $headers)->assertNotFound();
        $this->assertDatabaseHas('contacts', ['id' => $active->id, 'deleted_at' => null]);

        // Another user's trashed contact cannot be force deleted.
        $otherTrashed = Contact::factory()->for($otherUser)->create();
        $otherTrashed->delete();
        $this->deleteJson("/api/contacts/{$otherTrashed->id}/force-delete", [], $headers)->assertNotFound();
        $this->assertSoftDeleted('contacts', ['id' => $otherTrashed->id]);

        // Unknown contact.
        $this->deleteJson('/api/contacts/999999/force-delete', [], $headers)->assertNotFound();
    }

    public function test_user_cannot_soft_delete_another_users_contact(): void
    {
        $contact = Contact::factory()->create();
        $headers = $this->authHeaders(User::factory()->create());

        $this->deleteJson("/api/contacts/{$contact->id}", [], $headers)->assertNotFound();

        $this->assertNotSoftDeleted('contacts', ['id' => $contact->id]);
    }

    public function test_trash_route_is_not_treated_as_a_contact_id(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $contact->delete();

        $this->getJson('/api/contacts/trash', $this->authHeaders($user))
            ->assertOk()
            ->assertJsonStructure(['data', 'links', 'meta']);
    }
}
