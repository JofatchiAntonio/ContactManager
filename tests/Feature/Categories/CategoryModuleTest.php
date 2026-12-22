<?php

namespace Tests\Feature\Categories;

use App\Models\Category;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryModuleTest extends TestCase
{
    use RefreshDatabase;

    private function authHeaders(User $user): array
    {
        $token = auth('api')->login($user);

        return ['Authorization' => "Bearer {$token}"];
    }

    public function test_categories_endpoints_require_authentication(): void
    {
        $category = Category::factory()->create();

        $this->getJson('/api/categories')->assertUnauthorized();
        $this->postJson('/api/categories', ['name' => 'Família'])->assertUnauthorized();
        $this->getJson("/api/categories/{$category->id}")->assertUnauthorized();
        $this->putJson("/api/categories/{$category->id}", ['name' => 'Amigos'])->assertUnauthorized();
        $this->deleteJson("/api/categories/{$category->id}")->assertUnauthorized();

        $this->assertDatabaseHas('categories', ['id' => $category->id]);
    }

    public function test_user_can_create_a_category(): void
    {
        $user = User::factory()->create();

        $response = $this->postJson('/api/categories', [
            'name' => 'Família',
            'description' => 'Contactos de família',
        ], $this->authHeaders($user));

        $response->assertCreated()
            ->assertJsonStructure([
                'message',
                'data' => ['id', 'name', 'description', 'created_at', 'updated_at'],
            ])
            ->assertJsonPath('data.name', 'Família')
            ->assertJsonPath('data.description', 'Contactos de família');

        $this->assertDatabaseHas('categories', [
            'id' => $response->json('data.id'),
            'user_id' => $user->id,
            'name' => 'Família',
        ]);
    }

    public function test_category_can_be_created_without_description(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/categories', ['name' => 'Amigos'], $this->authHeaders($user))
            ->assertCreated()
            ->assertJsonPath('data.name', 'Amigos')
            ->assertJsonPath('data.description', null);
    }

    public function test_create_category_validates_input(): void
    {
        $user = User::factory()->create();
        Category::factory()->for($user)->create(['name' => 'Família']);
        $headers = $this->authHeaders($user);

        $this->postJson('/api/categories', [], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        $this->postJson('/api/categories', ['name' => str_repeat('a', 101)], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        // Duplicated name for the same user is rejected.
        $this->postJson('/api/categories', ['name' => 'Família'], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name'])
            ->assertJsonPath('errors.name.0', 'Já existe uma categoria com este nome.');
    }

    public function test_two_users_can_have_categories_with_the_same_name(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        Category::factory()->for($otherUser)->create(['name' => 'Família']);

        $this->postJson('/api/categories', ['name' => 'Família'], $this->authHeaders($user))
            ->assertCreated();
    }

    public function test_user_only_lists_their_own_categories(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $first = Category::factory()->for($user)->create(['name' => 'Família']);
        $second = Category::factory()->for($user)->create(['name' => 'Trabalho']);
        Category::factory()->for($otherUser)->create(['name' => 'Outra']);

        $this->getJson('/api/categories', $this->authHeaders($user))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure([
                'data' => [['id', 'name', 'description', 'created_at', 'updated_at']],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('data.1.id', $first->id);
    }

    public function test_user_can_view_a_single_category(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create([
            'name' => 'Trabalho',
            'description' => 'Contactos profissionais',
        ]);

        $this->getJson("/api/categories/{$category->id}", $this->authHeaders($user))
            ->assertOk()
            ->assertJsonPath('data.id', $category->id)
            ->assertJsonPath('data.name', 'Trabalho')
            ->assertJsonPath('data.description', 'Contactos profissionais');
    }

    public function test_user_cannot_view_update_or_delete_another_users_category(): void
    {
        $category = Category::factory()->create(['name' => 'Família']);
        $headers = $this->authHeaders(User::factory()->create());

        $this->getJson("/api/categories/{$category->id}", $headers)
            ->assertNotFound()
            ->assertJsonPath('message', 'Recurso não encontrado.');

        $this->putJson("/api/categories/{$category->id}", ['name' => 'Hacked'], $headers)
            ->assertNotFound();

        $this->deleteJson("/api/categories/{$category->id}", [], $headers)
            ->assertNotFound();

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Família',
        ]);
    }

    public function test_unknown_category_returns_not_found(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $this->getJson('/api/categories/999999', $headers)->assertNotFound();
        $this->getJson('/api/categories/abc', $headers)->assertNotFound();
    }

    public function test_user_can_update_a_category(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create([
            'name' => 'Família',
            'description' => 'Descrição antiga',
        ]);
        Category::factory()->for($user)->create(['name' => 'Trabalho']);
        $headers = $this->authHeaders($user);

        // Full update with PUT.
        $this->putJson("/api/categories/{$category->id}", [
            'name' => 'Amigos',
            'description' => 'Descrição nova',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('data.name', 'Amigos')
            ->assertJsonPath('data.description', 'Descrição nova');

        // Partial update with PATCH.
        $this->patchJson("/api/categories/{$category->id}", ['description' => null], $headers)
            ->assertOk()
            ->assertJsonPath('data.name', 'Amigos')
            ->assertJsonPath('data.description', null);
    }

    public function test_update_category_validates_input(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create(['name' => 'Família']);
        Category::factory()->for($user)->create(['name' => 'Trabalho']);
        $headers = $this->authHeaders($user);

        $this->putJson("/api/categories/{$category->id}", ['name' => ''], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        // Name of another category of the same user is rejected.
        $this->putJson("/api/categories/{$category->id}", ['name' => 'Trabalho'], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        // Keeping its own name is allowed.
        $this->putJson("/api/categories/{$category->id}", ['name' => 'Família'], $headers)
            ->assertOk();
    }

    public function test_user_can_delete_a_category(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create();
        $contact = Contact::factory()->for($user)->create();
        $category->contacts()->attach($contact);

        $this->deleteJson("/api/categories/{$category->id}", [], $this->authHeaders($user))
            ->assertOk()
            ->assertJsonPath('message', 'Categoria eliminada com sucesso.');

        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
        // Pivot rows are removed, but the contact itself is kept.
        $this->assertDatabaseMissing('category_contact', ['category_id' => $category->id]);
        $this->assertDatabaseHas('contacts', ['id' => $contact->id]);

        $this->getJson("/api/categories/{$category->id}", $this->authHeaders($user))
            ->assertNotFound();
    }

    public function test_contacts_and_categories_have_a_many_to_many_relationship(): void
    {
        $user = User::factory()->create();
        $contactA = Contact::factory()->for($user)->create();
        $contactB = Contact::factory()->for($user)->create();
        $family = Category::factory()->for($user)->create(['name' => 'Família']);
        $work = Category::factory()->for($user)->create(['name' => 'Trabalho']);

        // A contact can belong to several categories.
        $contactA->categories()->attach([$family->id, $work->id]);
        // A category can contain several contacts.
        $family->contacts()->attach($contactB);

        $this->assertCount(2, $contactA->fresh()->categories);
        $this->assertEqualsCanonicalizing(
            ['Família', 'Trabalho'],
            $contactA->fresh()->categories->pluck('name')->all(),
        );
        $this->assertEqualsCanonicalizing(
            [$contactA->id, $contactB->id],
            $family->fresh()->contacts->pluck('id')->all(),
        );
        $this->assertCount(1, $work->fresh()->contacts);
    }

    public function test_soft_deleting_a_contact_keeps_category_associations_until_force_delete(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $category = Category::factory()->for($user)->create();
        $category->contacts()->attach($contact);
        $headers = $this->authHeaders($user);

        // Soft delete keeps the association but the contact is hidden everywhere.
        $this->deleteJson("/api/contacts/{$contact->id}", [], $headers)->assertOk();

        $this->assertDatabaseHas('category_contact', ['contact_id' => $contact->id]);
        $this->assertCount(0, $category->fresh()->contacts);

        $this->getJson("/api/categories/{$category->id}/contacts", $headers)
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Force delete removes the association permanently; the category is kept.
        $this->deleteJson("/api/contacts/{$contact->id}/force-delete", [], $headers)->assertOk();

        $this->assertDatabaseMissing('category_contact', ['contact_id' => $contact->id]);
        $this->assertDatabaseHas('categories', ['id' => $category->id]);
    }
}
