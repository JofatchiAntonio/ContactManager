<?php

namespace Tests\Feature\Categories;

use App\Models\Category;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactCategoryModuleTest extends TestCase
{
    use RefreshDatabase;

    private function authHeaders(User $user): array
    {
        $token = auth('api')->login($user);

        return ['Authorization' => "Bearer {$token}"];
    }

    public function test_contact_category_endpoints_require_authentication(): void
    {
        $contact = Contact::factory()->create();
        $category = Category::factory()->create();

        $this->getJson("/api/contacts/{$contact->id}/categories")->assertUnauthorized();
        $this->postJson("/api/contacts/{$contact->id}/categories", ['category_id' => $category->id])->assertUnauthorized();
        $this->deleteJson("/api/contacts/{$contact->id}/categories/{$category->id}")->assertUnauthorized();
        $this->getJson("/api/categories/{$category->id}/contacts")->assertUnauthorized();
    }

    public function test_user_can_associate_a_category_with_their_contact(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $category = Category::factory()->for($user)->create(['name' => 'Família']);

        $this->postJson("/api/contacts/{$contact->id}/categories", [
            'category_id' => $category->id,
        ], $this->authHeaders($user))
            ->assertCreated()
            ->assertJsonPath('data.id', $category->id)
            ->assertJsonPath('data.name', 'Família');

        $this->assertDatabaseHas('category_contact', [
            'contact_id' => $contact->id,
            'category_id' => $category->id,
        ]);
    }

    public function test_associating_the_same_category_twice_is_idempotent(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $category = Category::factory()->for($user)->create();
        $headers = $this->authHeaders($user);

        $this->postJson("/api/contacts/{$contact->id}/categories", ['category_id' => $category->id], $headers)
            ->assertCreated();
        $this->postJson("/api/contacts/{$contact->id}/categories", ['category_id' => $category->id], $headers)
            ->assertCreated();

        $this->assertDatabaseCount('category_contact', 1);
    }

    public function test_contact_can_belong_to_multiple_categories(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $family = Category::factory()->for($user)->create(['name' => 'Família']);
        $work = Category::factory()->for($user)->create(['name' => 'Trabalho']);
        $headers = $this->authHeaders($user);

        $this->postJson("/api/contacts/{$contact->id}/categories", ['category_id' => $family->id], $headers)->assertCreated();
        $this->postJson("/api/contacts/{$contact->id}/categories", ['category_id' => $work->id], $headers)->assertCreated();

        $this->getJson("/api/contacts/{$contact->id}/categories", $headers)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $family->id)
            ->assertJsonPath('data.1.id', $work->id);
    }

    public function test_associating_a_category_validates_input(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $otherUsersCategory = Category::factory()->create();
        $headers = $this->authHeaders($user);

        $this->postJson("/api/contacts/{$contact->id}/categories", [], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id']);

        $this->postJson("/api/contacts/{$contact->id}/categories", ['category_id' => 999999], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id']);

        // A category owned by another user cannot be used.
        $this->postJson("/api/contacts/{$contact->id}/categories", [
            'category_id' => $otherUsersCategory->id,
        ], $headers)->assertUnprocessable()->assertJsonValidationErrors(['category_id']);

        $this->assertDatabaseCount('category_contact', 0);
    }

    public function test_user_cannot_associate_categories_with_another_users_contact(): void
    {
        $contact = Contact::factory()->create();
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create();

        $this->postJson("/api/contacts/{$contact->id}/categories", [
            'category_id' => $category->id,
        ], $this->authHeaders($user))
            ->assertNotFound()
            ->assertJsonPath('message', 'Recurso não encontrado.');

        $this->assertDatabaseCount('category_contact', 0);
    }

    public function test_user_can_list_the_categories_of_their_contact(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $family = Category::factory()->for($user)->create(['name' => 'Família']);
        $work = Category::factory()->for($user)->create(['name' => 'Trabalho']);
        Category::factory()->for($user)->create(['name' => 'Não associada']);

        // Only the categories attached to this contact are returned.
        $contact->categories()->attach($family);
        $otherContact = Contact::factory()->for($user)->create();
        $otherContact->categories()->attach($work);

        $this->getJson("/api/contacts/{$contact->id}/categories", $this->authHeaders($user))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $family->id);

        // A contact without categories returns an empty list.
        $emptyContact = Contact::factory()->for($user)->create();

        $this->getJson("/api/contacts/{$emptyContact->id}/categories", $this->authHeaders($user))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_user_cannot_list_categories_of_another_users_contact(): void
    {
        $contact = Contact::factory()->create();

        $this->getJson("/api/contacts/{$contact->id}/categories", $this->authHeaders(User::factory()->create()))
            ->assertNotFound();
    }

    public function test_user_can_remove_a_category_from_their_contact(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $category = Category::factory()->for($user)->create();
        $category->contacts()->attach($contact);
        $headers = $this->authHeaders($user);

        $this->deleteJson("/api/contacts/{$contact->id}/categories/{$category->id}", [], $headers)
            ->assertOk()
            ->assertJsonPath('message', 'Categoria removida do contacto com sucesso.');

        $this->assertDatabaseMissing('category_contact', [
            'contact_id' => $contact->id,
            'category_id' => $category->id,
        ]);
        // The contact and the category are kept.
        $this->assertDatabaseHas('contacts', ['id' => $contact->id]);
        $this->assertDatabaseHas('categories', ['id' => $category->id]);
    }

    public function test_removing_a_category_that_is_not_associated_returns_not_found(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $category = Category::factory()->for($user)->create();

        $this->deleteJson("/api/contacts/{$contact->id}/categories/{$category->id}", [], $this->authHeaders($user))
            ->assertNotFound();
    }

    public function test_user_cannot_remove_categories_from_another_users_contact_or_using_another_users_category(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->create();
        $category = Category::factory()->for($user)->create();
        $contact->categories()->attach($category);
        $headers = $this->authHeaders($user);

        // Contact belongs to another user.
        $this->deleteJson("/api/contacts/{$contact->id}/categories/{$category->id}", [], $headers)
            ->assertNotFound();

        $ownContact = Contact::factory()->for($user)->create();
        $otherCategory = Category::factory()->create();
        $ownContact->categories()->attach($otherCategory);

        // Category belongs to another user.
        $this->deleteJson("/api/contacts/{$ownContact->id}/categories/{$otherCategory->id}", [], $headers)
            ->assertNotFound();

        $this->assertDatabaseHas('category_contact', [
            'contact_id' => $contact->id,
            'category_id' => $category->id,
        ]);
    }

    public function test_user_can_list_the_contacts_of_their_category(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create();
        $contactA = Contact::factory()->for($user)->create(['name' => 'Ana']);
        $contactB = Contact::factory()->for($user)->create(['name' => 'Bruno']);
        Contact::factory()->for($user)->create(['name' => 'Não associado']);

        $category->contacts()->attach([$contactA->id, $contactB->id]);

        $this->getJson("/api/categories/{$category->id}/contacts", $this->authHeaders($user))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $contactA->id)
            ->assertJsonPath('data.1.id', $contactB->id)
            ->assertJsonPath('data.0.name', 'Ana');
    }

    public function test_user_cannot_list_contacts_of_another_users_category(): void
    {
        $category = Category::factory()->create();

        $this->getJson("/api/categories/{$category->id}/contacts", $this->authHeaders(User::factory()->create()))
            ->assertNotFound();
    }
}
