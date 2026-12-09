<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ModuleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HomeownerAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_homeowner_can_register_a_resident_and_pet_with_a_scannable_public_card(): void
    {
        $homeowner = User::factory()->create(['role' => 'homeowner', 'name' => 'Alex Owner', 'unit_no' => 'A-101', 'phone' => '09171234567']);
        ModuleAccess::ensureFor($homeowner);

        $this->actingAs($homeowner)->post(route('homeowner-account.residents.store'), [
            'full_name' => 'Jamie Owner', 'relationship' => 'Spouse', 'phone' => '09170000000',
        ])->assertRedirect();
        $this->actingAs($homeowner)->post(route('homeowner-account.pets.store'), [
            'name' => 'Milo', 'type' => 'Dog', 'sex' => 'male', 'vaccination_status' => 'dog_6_in_1', 'show_owner_contact' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('homeowner_residents', ['homeowner_id' => $homeowner->id, 'full_name' => 'Jamie Owner', 'status' => 'active']);
        $pet = DB::table('homeowner_pets')->where('homeowner_id', $homeowner->id)->first();
        $this->assertNotNull($pet);
        $this->assertSame('dog_6_in_1', $pet->vaccination_status);
        $this->get(route('homeowner-account.pets.qr', $pet->id))->assertOk()->assertHeader('content-type', 'image/svg+xml');
        $this->get(route('pets.public-card', $pet->qr_token))->assertOk()->assertSee('Milo')->assertSee('Alex Owner')->assertSee('A-101');
    }
}
