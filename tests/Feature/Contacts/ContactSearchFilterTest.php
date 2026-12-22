<?php

namespace Tests\Feature\Contacts;

use App\Models\Address;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Phone;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactSearchFilterTest extends TestCase
{
    use RefreshDatabase;

    private function authHeaders(User $user): array
    {
        $token = auth('api')->login($user);

        return ['Authorization' => "Bearer {$token}"];
    }

    private function listContacts(User $user, array $query = [])
    {
        $url = '/api/contacts'.($query === [] ? '' : '?'.http_build_query($query));

        return $this->getJson($url, $this->authHeaders($user));
    }

    public function test_search_matches_contact_name(): void
    {
        $user = User::factory()->create();
        Contact::factory()->for($user)->create(['name' => 'João Silva']);
        Contact::factory()->for($user)->create(['name' => 'Maria Santos']);

        $this->listContacts($user, ['search' => 'João'])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'João Silva')
            ->assertJsonPath('meta.total', 1);
    }

    public function test_search_matches_contact_email(): void
    {
        $user = User::factory()->create();
        Contact::factory()->for($user)->create(['email' => 'ana@empresa.com']);
        Contact::factory()->for($user)->create(['email' => 'bruno@outra.com']);

        $this->listContacts($user, ['search' => 'empresa'])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'ana@empresa.com');
    }

    public function test_search_matches_contact_company(): void
    {
        $user = User::factory()->create();
        Contact::factory()->for($user)->create(['company' => 'Microsoft Angola']);
        Contact::factory()->for($user)->create(['company' => 'Google']);

        $this->listContacts($user, ['search' => 'Microsoft'])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.company', 'Microsoft Angola');
    }

    public function test_search_matches_legacy_phone_column_and_related_phone_numbers(): void
    {
        $user = User::factory()->create();

        $legacy = Contact::factory()->for($user)->create(['phone' => '912 345 678']);
        $withPhone = Contact::factory()->for($user)->create(['phone' => null]);
        Phone::factory()->for($withPhone)->create(['phone_number' => '933 111 222']);
        Contact::factory()->for($user)->create(['phone' => '211 000 000']);

        $this->listContacts($user, ['search' => '345'])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $legacy->id);

        $this->listContacts($user, ['search' => '933'])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $withPhone->id);
    }

    public function test_search_only_returns_contacts_of_the_authenticated_user(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        Contact::factory()->for($otherUser)->create(['name' => 'João Silva']);
        $own = Contact::factory()->for($user)->create(['name' => 'João Costa']);

        $this->listContacts($user, ['search' => 'João'])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $own->id);
    }

    public function test_filter_by_category(): void
    {
        $user = User::factory()->create();
        $family = Category::factory()->for($user)->create(['name' => 'Família']);
        $work = Category::factory()->for($user)->create(['name' => 'Trabalho']);

        $familyContact = Contact::factory()->for($user)->create(['name' => 'Ana']);
        $familyContact->categories()->attach($family);

        $workContact = Contact::factory()->for($user)->create(['name' => 'Bruno']);
        $workContact->categories()->attach($work);

        Contact::factory()->for($user)->create(['name' => 'Sem categoria']);

        $this->listContacts($user, ['category_id' => $family->id])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $familyContact->id);

        $this->listContacts($user, ['category_id' => $work->id])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $workContact->id);
    }

    public function test_filter_by_category_validates_the_category(): void
    {
        $user = User::factory()->create();
        $otherUsersCategory = Category::factory()->create();

        $this->listContacts($user, ['category_id' => 999999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id']);

        // A category owned by another user cannot be used as a filter.
        $this->listContacts($user, ['category_id' => $otherUsersCategory->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id']);

        $this->listContacts($user, ['category_id' => 'abc'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id']);
    }

    public function test_filter_by_company(): void
    {
        $user = User::factory()->create();
        $microsoft = Contact::factory()->for($user)->create(['company' => 'Microsoft']);
        Contact::factory()->for($user)->create(['company' => 'Google']);

        $this->listContacts($user, ['company' => 'Micro'])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $microsoft->id);
    }

    public function test_filter_by_city_uses_the_contact_addresses(): void
    {
        $user = User::factory()->create();
        $luanda = Contact::factory()->for($user)->create(['name' => 'Ana']);
        Address::factory()->for($luanda)->create(['city' => 'Luanda']);

        $benguela = Contact::factory()->for($user)->create(['name' => 'Bruno']);
        Address::factory()->for($benguela)->create(['city' => 'Benguela']);

        Contact::factory()->for($user)->create(['name' => 'Sem endereço']);

        $this->listContacts($user, ['city' => 'Luanda'])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $luanda->id);
    }

    public function test_filter_by_favorites(): void
    {
        $user = User::factory()->create();
        Contact::factory()->for($user)->create(['name' => 'Favorito 1', 'is_favorite' => true]);
        Contact::factory()->for($user)->create(['name' => 'Favorito 2', 'is_favorite' => true]);
        Contact::factory()->for($user)->create(['name' => 'Normal', 'is_favorite' => false]);

        $this->listContacts($user, ['is_favorite' => 'true'])
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2);

        $this->listContacts($user, ['is_favorite' => '1'])
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->listContacts($user, ['is_favorite' => 'false'])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Normal');

        $this->listContacts($user, ['is_favorite' => '0'])
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_invalid_is_favorite_filter_returns_validation_error(): void
    {
        $user = User::factory()->create();

        $this->listContacts($user, ['is_favorite' => 'maybe'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_favorite']);
    }

    public function test_sort_contacts_by_name_ascending_and_descending(): void
    {
        $user = User::factory()->create();
        Contact::factory()->for($user)->create(['name' => 'Carlos']);
        Contact::factory()->for($user)->create(['name' => 'Ana']);
        Contact::factory()->for($user)->create(['name' => 'Bruno']);

        $ascending = $this->listContacts($user, ['sort_by' => 'name', 'sort_order' => 'asc'])
            ->assertOk();

        $this->assertSame(['Ana', 'Bruno', 'Carlos'], array_column($ascending->json('data'), 'name'));

        $descending = $this->listContacts($user, ['sort_by' => 'name', 'sort_order' => 'desc'])
            ->assertOk();

        $this->assertSame(['Carlos', 'Bruno', 'Ana'], array_column($descending->json('data'), 'name'));
    }

    public function test_sort_defaults_to_most_recent_contacts(): void
    {
        $user = User::factory()->create();
        $first = Contact::factory()->for($user)->create(['name' => 'Primeiro']);
        $second = Contact::factory()->for($user)->create(['name' => 'Segundo']);

        $this->listContacts($user)
            ->assertOk()
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('data.1.id', $first->id);
    }

    public function test_invalid_sort_parameters_return_validation_errors(): void
    {
        $user = User::factory()->create();

        $this->listContacts($user, ['sort_by' => 'password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sort_by']);

        $this->listContacts($user, ['sort_order' => 'sideways'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sort_order']);
    }

    public function test_pagination_with_per_page_and_page(): void
    {
        $user = User::factory()->create();
        Contact::factory()->count(12)->for($user)->create();

        $firstPage = $this->listContacts($user, ['per_page' => 5, 'page' => 1])
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 5)
            ->assertJsonPath('meta.total', 12)
            ->assertJsonPath('meta.last_page', 3);

        $this->listContacts($user, ['per_page' => 5, 'page' => 2])
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.current_page', 2);

        $this->listContacts($user, ['per_page' => 5, 'page' => 3])
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.current_page', 3);

        $this->assertCount(5, $firstPage->json('data'));
    }

    public function test_default_pagination_returns_fifteen_contacts_per_page(): void
    {
        $user = User::factory()->create();
        Contact::factory()->count(16)->for($user)->create();

        $this->listContacts($user)
            ->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.total', 16)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_pagination_parameters_are_validated(): void
    {
        $user = User::factory()->create();

        $this->listContacts($user, ['per_page' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page']);

        $this->listContacts($user, ['per_page' => 101])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page']);

        $this->listContacts($user, ['per_page' => 'abc'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page']);

        $this->listContacts($user, ['page' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['page']);
    }

    public function test_search_filters_sorting_and_pagination_can_be_combined(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create(['name' => 'Trabalho']);

        $silva = Contact::factory()->for($user)->create(['name' => 'João Silva']);
        $silva->categories()->attach($category);

        $costa = Contact::factory()->for($user)->create(['name' => 'João Costa']);
        $costa->categories()->attach($category);

        // Matches the search term but is not in the category.
        Contact::factory()->for($user)->create(['name' => 'João Pereira']);

        $firstPage = $this->listContacts($user, [
            'search' => 'João',
            'category_id' => $category->id,
            'sort_by' => 'name',
            'sort_order' => 'desc',
            'per_page' => 1,
            'page' => 1,
        ])->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.name', 'João Silva');

        $this->assertSame($silva->id, $firstPage->json('data.0.id'));

        $this->listContacts($user, [
            'search' => 'João',
            'category_id' => $category->id,
            'sort_by' => 'name',
            'sort_order' => 'desc',
            'per_page' => 1,
            'page' => 2,
        ])->assertOk()
            ->assertJsonPath('data.0.id', $costa->id);
    }

    public function test_is_favorite_can_be_set_on_create_and_update(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $created = $this->postJson('/api/contacts', [
            'name' => 'Ana Silva',
            'is_favorite' => true,
        ], $headers)
            ->assertCreated()
            ->assertJsonPath('data.is_favorite', true);

        $id = $created->json('data.id');

        $this->patchJson("/api/contacts/{$id}", ['is_favorite' => false], $headers)
            ->assertOk()
            ->assertJsonPath('data.is_favorite', false);

        $this->patchJson("/api/contacts/{$id}", ['is_favorite' => 'yes'], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_favorite']);
    }
}
