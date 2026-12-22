<?php

namespace Tests\Feature\Phones;

use App\Models\Contact;
use App\Models\Phone;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhoneModuleTest extends TestCase
{
    use RefreshDatabase;

    private function authHeaders(User $user): array
    {
        $token = auth('api')->login($user);

        return ['Authorization' => "Bearer {$token}"];
    }

    public function test_phones_endpoints_require_authentication(): void
    {
        $phone = Phone::factory()->create();
        $contactId = $phone->contact_id;

        $this->getJson("/api/contacts/{$contactId}/phones")->assertUnauthorized();
        $this->postJson("/api/contacts/{$contactId}/phones", ['phone_number' => '912 345 678'])->assertUnauthorized();
        $this->getJson("/api/phones/{$phone->id}")->assertUnauthorized();
        $this->putJson("/api/phones/{$phone->id}", ['phone_number' => '933 111 222'])->assertUnauthorized();
        $this->deleteJson("/api/phones/{$phone->id}")->assertUnauthorized();

        $this->assertDatabaseHas('phones', ['id' => $phone->id]);
    }

    public function test_user_can_add_a_phone_to_their_contact(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();

        $response = $this->postJson("/api/contacts/{$contact->id}/phones", [
            'phone_number' => '912 345 678',
            'type' => 'mobile',
        ], $this->authHeaders($user));

        $response->assertCreated()
            ->assertJsonStructure([
                'message',
                'data' => ['id', 'contact_id', 'phone_number', 'type', 'created_at', 'updated_at'],
            ])
            ->assertJsonPath('data.contact_id', $contact->id)
            ->assertJsonPath('data.phone_number', '912 345 678')
            ->assertJsonPath('data.type', 'mobile');

        $this->assertDatabaseHas('phones', [
            'id' => $response->json('data.id'),
            'contact_id' => $contact->id,
            'phone_number' => '912 345 678',
            'type' => 'mobile',
        ]);
    }

    public function test_type_defaults_to_other_when_omitted(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();

        $this->postJson("/api/contacts/{$contact->id}/phones", [
            'phone_number' => '211 234 567',
        ], $this->authHeaders($user))
            ->assertCreated()
            ->assertJsonPath('data.type', 'other');
    }

    public function test_add_phone_validates_input(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $headers = $this->authHeaders($user);

        $this->postJson("/api/contacts/{$contact->id}/phones", [], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['phone_number']);

        $this->postJson("/api/contacts/{$contact->id}/phones", [
            'phone_number' => str_repeat('9', 31),
            'type' => str_repeat('a', 31),
        ], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['phone_number', 'type']);
    }

    public function test_user_cannot_add_phone_to_another_users_contact(): void
    {
        $contact = Contact::factory()->create();
        $headers = $this->authHeaders(User::factory()->create());

        $this->postJson("/api/contacts/{$contact->id}/phones", [
            'phone_number' => '912 345 678',
        ], $headers)
            ->assertNotFound()
            ->assertJsonPath('message', 'Recurso não encontrado.');

        $this->assertDatabaseCount('phones', 0);
    }

    public function test_user_can_list_the_phones_of_their_contact(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $otherContact = Contact::factory()->for($user)->create();

        $first = Phone::factory()->for($contact)->create(['phone_number' => '912 000 001']);
        $second = Phone::factory()->for($contact)->create(['phone_number' => '912 000 002']);
        Phone::factory()->for($otherContact)->create();

        $this->getJson("/api/contacts/{$contact->id}/phones", $this->authHeaders($user))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.1.id', $second->id)
            ->assertJsonPath('data.0.contact_id', $contact->id);

        // A contact without phones returns an empty list.
        $emptyContact = Contact::factory()->for($user)->create();

        $this->getJson("/api/contacts/{$emptyContact->id}/phones", $this->authHeaders($user))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_user_cannot_list_phones_of_another_users_contact(): void
    {
        $contact = Contact::factory()->create();
        Phone::factory()->for($contact)->create();

        $this->getJson("/api/contacts/{$contact->id}/phones", $this->authHeaders(User::factory()->create()))
            ->assertNotFound();
    }

    public function test_user_can_view_a_single_phone(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $phone = Phone::factory()->for($contact)->create(['phone_number' => '912 345 678', 'type' => 'work']);

        $this->getJson("/api/phones/{$phone->id}", $this->authHeaders($user))
            ->assertOk()
            ->assertJsonPath('data.id', $phone->id)
            ->assertJsonPath('data.phone_number', '912 345 678')
            ->assertJsonPath('data.type', 'work');
    }

    public function test_user_cannot_view_update_or_delete_another_users_phone(): void
    {
        $phone = Phone::factory()->create(['phone_number' => '912 345 678']);
        $headers = $this->authHeaders(User::factory()->create());

        $this->getJson("/api/phones/{$phone->id}", $headers)
            ->assertNotFound()
            ->assertJsonPath('message', 'Recurso não encontrado.');

        $this->putJson("/api/phones/{$phone->id}", ['phone_number' => '999 999 999'], $headers)
            ->assertNotFound();

        $this->deleteJson("/api/phones/{$phone->id}", [], $headers)
            ->assertNotFound();

        $this->assertDatabaseHas('phones', [
            'id' => $phone->id,
            'phone_number' => '912 345 678',
        ]);
    }

    public function test_unknown_phone_returns_not_found(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $this->getJson('/api/phones/999999', $headers)->assertNotFound();
        $this->getJson('/api/contacts/999999/phones', $headers)->assertNotFound();
        $this->getJson('/api/phones/abc', $headers)->assertNotFound();
    }

    public function test_user_can_update_a_phone(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $phone = Phone::factory()->for($contact)->create([
            'phone_number' => '912 345 678',
            'type' => 'mobile',
        ]);

        $headers = $this->authHeaders($user);

        // Full update with PUT.
        $this->putJson("/api/phones/{$phone->id}", [
            'phone_number' => '933 111 222',
            'type' => 'work',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('data.phone_number', '933 111 222')
            ->assertJsonPath('data.type', 'work')
            ->assertJsonPath('data.contact_id', $contact->id);

        // Partial update with PATCH.
        $this->patchJson("/api/phones/{$phone->id}", ['type' => 'home'], $headers)
            ->assertOk()
            ->assertJsonPath('data.phone_number', '933 111 222')
            ->assertJsonPath('data.type', 'home');
    }

    public function test_update_phone_validates_input(): void
    {
        $user = User::factory()->create();
        $phone = Phone::factory()->create();
        $phone->contact->update(['user_id' => $user->id]);
        $headers = $this->authHeaders($user);

        $this->putJson("/api/phones/{$phone->id}", ['phone_number' => ''], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['phone_number']);

        $this->putJson("/api/phones/{$phone->id}", ['phone_number' => str_repeat('9', 31)], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['phone_number']);
    }

    public function test_user_can_delete_a_phone(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $phone = Phone::factory()->for($contact)->create();
        $headers = $this->authHeaders($user);

        $this->deleteJson("/api/phones/{$phone->id}", [], $headers)
            ->assertOk()
            ->assertJsonPath('message', 'Telefone eliminado com sucesso.');

        $this->assertDatabaseMissing('phones', ['id' => $phone->id]);
        $this->assertDatabaseHas('contacts', ['id' => $contact->id]);

        // The contact's list no longer includes the deleted phone.
        $this->getJson("/api/contacts/{$contact->id}/phones", $headers)
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_soft_deleting_a_contact_keeps_its_phones_until_force_delete(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $phones = Phone::factory()->count(2)->for($contact)->create();
        $headers = $this->authHeaders($user);

        // Soft delete keeps the phone rows (hidden through the trashed contact).
        $this->deleteJson("/api/contacts/{$contact->id}", [], $headers)->assertOk();

        foreach ($phones as $phone) {
            $this->assertDatabaseHas('phones', ['id' => $phone->id]);
        }

        $this->getJson("/api/phones/{$phones->first()->id}", $headers)->assertNotFound();

        // Force delete removes them permanently.
        $this->deleteJson("/api/contacts/{$contact->id}/force-delete", [], $headers)->assertOk();

        foreach ($phones as $phone) {
            $this->assertDatabaseMissing('phones', ['id' => $phone->id]);
        }
    }

    public function test_contact_id_cannot_be_overridden_through_the_payload(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $otherContact = Contact::factory()->for($user)->create();
        $headers = $this->authHeaders($user);

        $response = $this->postJson("/api/contacts/{$contact->id}/phones", [
            'phone_number' => '912 345 678',
            'contact_id' => $otherContact->id,
        ], $headers)->assertCreated();

        $this->assertDatabaseHas('phones', [
            'id' => $response->json('data.id'),
            'contact_id' => $contact->id,
        ]);
    }
}
