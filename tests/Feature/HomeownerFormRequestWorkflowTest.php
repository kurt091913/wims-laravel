<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ModuleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_approved_homeowner_can_save_and_edit_only_their_own_visitor_form(): void
    {
        $homeowner = User::factory()->create(['role' => 'homeowner']);
        $anotherHomeowner = User::factory()->create(['role' => 'homeowner']);
        $admin = User::factory()->create(['role' => 'admin']);
        $index = route('forms.visitor-access.index');
        $store = route('forms.visitor-access.store');

        $requestId = DB::table('homeowner_form_requests')->insertGetId([
            'reference_no' => 'RFR-VISITOR-TEST',
            'requester_id' => $homeowner->id,
            'form_type' => 'visitor-access',
            'subject' => 'Guest visit',
            'details' => 'Visitor pre-authorization for a guest.',
            'status' => 'approved',
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $form = [
            'expected_arrival_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'visitor_full_name' => 'Approved Guest',
            'visitor_count' => 1,
            'unit_to_visit' => 'A-101',
            'resident_host' => $homeowner->name,
            'purpose_of_visit' => 'Family visit',
            'pre_authorized_by' => $homeowner->name,
        ];
        $otherRecord = DB::table('visitor_pre_authorizations')->insertGetId(array_replace($form, [
            'visitor_full_name' => 'Another Household Guest',
            'created_by' => $anotherHomeowner->id,
        ]));

        $this->actingAs($homeowner)->post($store, $form)->assertForbidden();
        $this->get(route('forms.requests.fill', $requestId))->assertRedirect($index);
        $this->from($index)->post($store, $form)->assertRedirect($index)->assertSessionHasNoErrors();
        $record = DB::table('visitor_pre_authorizations')->where('created_by', $homeowner->id)->value('id');
        $this->assertNotNull($record);

        $savedPage = route('forms.visitor-access.index', ['record' => $record]);
        $update = route('forms.visitor-access.update', $record);
        $this->get($savedPage)->assertOk()->assertSee('Approved Guest')->assertDontSee('Another Household Guest');
        $this->from($savedPage)->post($update, array_replace($form, [
            '_method' => 'PATCH',
            'purpose_of_visit' => 'Updated visit details',
        ]))->assertRedirect($savedPage)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('visitor_pre_authorizations', [
            'id' => $record,
            'created_by' => $homeowner->id,
            'purpose_of_visit' => 'Updated visit details',
        ]);

        $this->get(route('forms.visitor-access.index', ['record' => $otherRecord]))->assertNotFound();
        $this->patch(route('forms.visitor-access.update', $otherRecord), $form)->assertNotFound();
        $this->actingAs($anotherHomeowner)->patch($update, $form)->assertForbidden();
        $this->actingAs($admin)->patch($update, $form)->assertRedirect($savedPage)->assertSessionHasNoErrors();
    }
}
