<?php

namespace Tests\Feature\Addresses;

use App\Models\Address;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AddressModuleTest extends TestCase
{
    use RefreshDatabase;

    private function authHeaders(User $user): array
    {
        $token = auth('api')->login($user);

        return ['Authorization' => "Bearer {$token}"];
    }

    /**
     * A complete, valid address payload.
     *
     * @return array<string, string>
     */
    private function addressPayload(array $overrides = []): array
    {
        return array_merge([
            'type' => 'residential',
            'street' => 'Rua das Flores, 12',
            'city' => 'Luanda',
            'province' => 'Luanda',
            'country' => 'Angola',
            'postal_code' => '1000-001',
        ], $overrides);
    }

    public function test_addresses_endpoints_require_authentication(): void
    {
        $address = Address::factory()->create();
        $contactId = $address->contact_id;

        $this->getJson("/api/contacts/{$contactId}/addresses")->assertUnauthorized();
        $this->postJson("/api/contacts/{$contactId}/addresses", $this->addressPayload())->assertUnauthorized();
        $this->getJson("/api/addresses/{$address->id}")->assertUnauthorized();
        $this->putJson("/api/addresses/{$address->id}", ['city' => 'Benguela'])->assertUnauthorized();
        $this->deleteJson("/api/addresses/{$address->id}")->assertUnauthorized();

        $this->assertDatabaseHas('addresses', ['id' => $address->id]);
    }

    public function test_user_can_add_an_address_to_their_contact(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();

        $response = $this->postJson(
            "/api/contacts/{$contact->id}/addresses",
            $this->addressPayload(),
            $this->authHeaders($user),
        );

        $response->assertCreated()
            ->assertJsonStructure([
                'message',
                'data' => [
                    'id', 'contact_id', 'type', 'street', 'city',
                    'province', 'country', 'postal_code', 'created_at', 'updated_at',
                ],
            ])
            ->assertJsonPath('data.contact_id', $contact->id)
            ->assertJsonPath('data.type', 'residential')
            ->assertJsonPath('data.street', 'Rua das Flores, 12')
            ->assertJsonPath('data.city', 'Luanda')
            ->assertJsonPath('data.postal_code', '1000-001');

        $this->assertDatabaseHas('addresses', [
            'id' => $response->json('data.id'),
            'contact_id' => $contact->id,
            'street' => 'Rua das Flores, 12',
            'city' => 'Luanda',
        ]);
    }

    public function test_address_can_be_created_with_only_street_and_city(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();

        $this->postJson("/api/contacts/{$contact->id}/addresses", [
            'street' => 'Avenida 1º de Maio',
            'city' => 'Benguela',
        ], $this->authHeaders($user))
            ->assertCreated()
            ->assertJsonPath('data.type', 'other')
            ->assertJsonPath('data.province', null)
            ->assertJsonPath('data.country', null)
            ->assertJsonPath('data.postal_code', null);
    }

    public function test_add_address_validates_input(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $headers = $this->authHeaders($user);

        $this->postJson("/api/contacts/{$contact->id}/addresses", [], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['street', 'city']);

        $this->postJson("/api/contacts/{$contact->id}/addresses", [
            'street' => str_repeat('a', 256),
            'city' => str_repeat('b', 101),
            'type' => str_repeat('c', 31),
            'postal_code' => str_repeat('1', 21),
        ], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['street', 'city', 'type', 'postal_code']);
    }

    public function test_user_cannot_add_address_to_another_users_contact(): void
    {
        $contact = Contact::factory()->create();
        $headers = $this->authHeaders(User::factory()->create());

        $this->postJson("/api/contacts/{$contact->id}/addresses", $this->addressPayload(), $headers)
            ->assertNotFound()
            ->assertJsonPath('message', 'Recurso não encontrado.');

        $this->assertDatabaseCount('addresses', 0);
    }

    public function test_user_can_list_the_addresses_of_their_contact(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $otherContact = Contact::factory()->for($user)->create();

        $first = Address::factory()->for($contact)->create(['type' => 'residential']);
        $second = Address::factory()->for($contact)->create(['type' => 'work']);
        Address::factory()->for($otherContact)->create();

        $this->getJson("/api/contacts/{$contact->id}/addresses", $this->authHeaders($user))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.1.id', $second->id)
            ->assertJsonPath('data.0.contact_id', $contact->id);

        // A contact without addresses returns an empty list.
        $emptyContact = Contact::factory()->for($user)->create();

        $this->getJson("/api/contacts/{$emptyContact->id}/addresses", $this->authHeaders($user))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_user_cannot_list_addresses_of_another_users_contact(): void
    {
        $contact = Contact::factory()->create();
        Address::factory()->for($contact)->create();

        $this->getJson("/api/contacts/{$contact->id}/addresses", $this->authHeaders(User::factory()->create()))
            ->assertNotFound();
    }

    public function test_user_can_view_a_single_address(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $address = Address::factory()->for($contact)->create([
            'type' => 'work',
            'street' => 'Rua do Comércio, 5',
            'city' => 'Huambo',
        ]);

        $this->getJson("/api/addresses/{$address->id}", $this->authHeaders($user))
            ->assertOk()
            ->assertJsonPath('data.id', $address->id)
            ->assertJsonPath('data.type', 'work')
            ->assertJsonPath('data.street', 'Rua do Comércio, 5')
            ->assertJsonPath('data.city', 'Huambo');
    }

    public function test_user_cannot_view_update_or_delete_another_users_address(): void
    {
        $address = Address::factory()->create(['city' => 'Luanda']);
        $headers = $this->authHeaders(User::factory()->create());

        $this->getJson("/api/addresses/{$address->id}", $headers)
            ->assertNotFound()
            ->assertJsonPath('message', 'Recurso não encontrado.');

        $this->putJson("/api/addresses/{$address->id}", ['city' => 'Hacked'], $headers)
            ->assertNotFound();

        $this->deleteJson("/api/addresses/{$address->id}", [], $headers)
            ->assertNotFound();

        $this->assertDatabaseHas('addresses', [
            'id' => $address->id,
            'city' => 'Luanda',
        ]);
    }

    public function test_unknown_address_returns_not_found(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $this->getJson('/api/addresses/999999', $headers)->assertNotFound();
        $this->getJson('/api/contacts/999999/addresses', $headers)->assertNotFound();
        $this->getJson('/api/addresses/abc', $headers)->assertNotFound();
    }

    public function test_user_can_update_an_address(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $address = Address::factory()->for($contact)->create([
            'type' => 'residential',
            'street' => 'Rua das Flores, 12',
            'city' => 'Luanda',
        ]);

        $headers = $this->authHeaders($user);

        // Full update with PUT.
        $this->putJson("/api/addresses/{$address->id}", [
            'type' => 'work',
            'street' => 'Rua do Comércio, 5',
            'city' => 'Huambo',
            'province' => 'Huambo',
            'country' => 'Angola',
            'postal_code' => '2200-001',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('data.type', 'work')
            ->assertJsonPath('data.street', 'Rua do Comércio, 5')
            ->assertJsonPath('data.city', 'Huambo')
            ->assertJsonPath('data.contact_id', $contact->id);

        // Partial update with PATCH.
        $this->patchJson("/api/addresses/{$address->id}", ['city' => 'Lubango'], $headers)
            ->assertOk()
            ->assertJsonPath('data.city', 'Lubango')
            ->assertJsonPath('data.street', 'Rua do Comércio, 5');

        // Optional fields can be cleared.
        $this->patchJson("/api/addresses/{$address->id}", [
            'province' => null,
            'country' => null,
            'postal_code' => null,
        ], $headers)
            ->assertOk()
            ->assertJsonPath('data.province', null)
            ->assertJsonPath('data.country', null)
            ->assertJsonPath('data.postal_code', null);
    }

    public function test_update_address_validates_input(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $address = Address::factory()->for($contact)->create();
        $headers = $this->authHeaders($user);

        $this->putJson("/api/addresses/{$address->id}", ['street' => ''], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['street']);

        $this->putJson("/api/addresses/{$address->id}", ['city' => str_repeat('b', 101)], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['city']);

        $this->putJson("/api/addresses/{$address->id}", ['type' => null], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type']);
    }

    public function test_user_can_delete_an_address(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $address = Address::factory()->for($contact)->create();
        $headers = $this->authHeaders($user);

        $this->deleteJson("/api/addresses/{$address->id}", [], $headers)
            ->assertOk()
            ->assertJsonPath('message', 'Endereço eliminado com sucesso.');

        $this->assertDatabaseMissing('addresses', ['id' => $address->id]);
        $this->assertDatabaseHas('contacts', ['id' => $contact->id]);

        // The contact's list no longer includes the deleted address.
        $this->getJson("/api/contacts/{$contact->id}/addresses", $headers)
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_soft_deleting_a_contact_keeps_its_addresses_until_force_delete(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $addresses = Address::factory()->count(2)->for($contact)->create();
        $headers = $this->authHeaders($user);

        // Soft delete keeps the address rows (hidden through the trashed contact).
        $this->deleteJson("/api/contacts/{$contact->id}", [], $headers)->assertOk();

        foreach ($addresses as $address) {
            $this->assertDatabaseHas('addresses', ['id' => $address->id]);
        }

        $this->getJson("/api/addresses/{$addresses->first()->id}", $headers)->assertNotFound();

        // Force delete removes them permanently.
        $this->deleteJson("/api/contacts/{$contact->id}/force-delete", [], $headers)->assertOk();

        foreach ($addresses as $address) {
            $this->assertDatabaseMissing('addresses', ['id' => $address->id]);
        }
    }

    public function test_contact_id_cannot_be_overridden_through_the_payload(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $otherContact = Contact::factory()->for($user)->create();
        $headers = $this->authHeaders($user);

        $response = $this->postJson("/api/contacts/{$contact->id}/addresses", [
            ...$this->addressPayload(),
            'contact_id' => $otherContact->id,
        ], $headers)->assertCreated();

        $this->assertDatabaseHas('addresses', [
            'id' => $response->json('data.id'),
            'contact_id' => $contact->id,
        ]);
    }
}
