<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ModuleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeownerFormRequestWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_homeowner_can_submit_a_request_and_admin_can_approve_it(): void
    {
        $homeowner = User::factory()->create(['role' => 'homeowner', 'unit_no' => 'A-101']);
        $admin = User::factory()->create(['role' => 'admin']);
        ModuleAccess::ensureFor($homeowner);
        ModuleAccess::ensureFor($admin);

        $this->actingAs($homeowner)->get(route('forms.index'))
            ->assertOk()
            ->assertSee('Submit a request');

        $this->actingAs($homeowner)->post(route('forms.requests.store'), [
            'form_type' => 'amenity-reservation',
            'subject' => 'Birthday reservation',
            'requested_for' => '2026-12-20',
            'details' => 'I would like to reserve the function room for a family birthday party.',
        ])->assertRedirect(route('forms.index'));

        $request = \DB::table('homeowner_form_requests')->first();
        $this->assertNotNull($request);
        $this->assertSame($homeowner->id, $request->requester_id);
        $this->assertSame('submitted', $request->status);

        $this->actingAs($admin)->get(route('forms.requests.review'))
            ->assertOk()
            ->assertSee('Birthday reservation');
        $this->actingAs($admin)->patch(route('forms.requests.review.update', $request->id), [
            'status' => 'approved',
            'admin_comment' => 'Approved. Please observe the function room rules.',
        ])->assertRedirect(route('forms.requests.show', $request->id));

        $this->assertDatabaseHas('homeowner_form_requests', [
            'id' => $request->id,
            'status' => 'approved',
            'reviewed_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('homeowner_form_request_histories', [
            'form_request_id' => $request->id,
            'to_status' => 'approved',
        ]);
    }

    public function test_homeowner_cannot_open_someone_elses_request(): void
    {
        $owner = User::factory()->create(['role' => 'homeowner']);
        $otherHomeowner = User::factory()->create(['role' => 'homeowner']);
        ModuleAccess::ensureFor($owner);
        ModuleAccess::ensureFor($otherHomeowner);

        $requestId = \DB::table('homeowner_form_requests')->insertGetId([
            'reference_no' => 'RFR-2026-00001',
            'requester_id' => $owner->id,
            'form_type' => 'document-request',
            'subject' => 'Certificate of residence',
            'details' => 'Needed for a bank requirement.',
            'status' => 'submitted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($otherHomeowner)
            ->get(route('forms.requests.show', $requestId))
            ->assertForbidden();
    }
}
