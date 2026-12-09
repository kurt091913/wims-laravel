<?php

namespace Tests\Feature;

use App\Mail\RecordActivityMail;
use App\Models\User;
use App\Support\ModuleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RecordEmailNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_complaint_saves_and_real_status_changes_notify_requester(): void
    {
        Mail::fake();
        $user = User::factory()->create(['role' => 'admin']);
        $homeowner = User::factory()->create(['role' => 'homeowner']);
        ModuleAccess::ensureFor($user);
        ModuleAccess::ensureFor($homeowner);
        $this->actingAs($user)->post(route('complaints.store'), ['location' => 'Lobby', 'description' => 'Repair required'])->assertSessionHasNoErrors();
        $maintenanceId = DB::table('complaints')->latest('id')->value('id');
        $this->patch(route('complaints.review', $maintenanceId), ['status' => 'under_review'])->assertSessionHasNoErrors();
        $this->actingAs($homeowner)->post(route('neighbourhood-complaints.store'), ['location' => 'Lobby', 'description' => 'Repair required'])->assertSessionHasNoErrors();
        $neighbourhoodId = DB::table('tbl_neigbor_complaint')->latest('id')->value('id');
        $this->actingAs($user)->patch(route('neighbourhood-complaints.review', $neighbourhoodId), ['status' => 'under_review'])->assertSessionHasNoErrors();
        Mail::assertQueued(RecordActivityMail::class, 4);
        Mail::assertQueued(RecordActivityMail::class, fn ($mail) => $mail->hasTo($user->email)
            && $mail->activity === 'Status Updated' && $mail->details['Previous status'] === 'Submitted'
            && $mail->afterCommit === true);
    }

    public function test_bulk_fees_notify_each_homeowner_without_resending_skipped_bills(): void
    {
        Mail::fake();
        $president = User::factory()->create(['role' => 'president']);
        ModuleAccess::ensureFor($president);
        $owners = User::factory()->count(2)->create(['role' => 'homeowner']);
        $payload = ['billing_month' => '2026-09', 'amount' => 500, 'due_date' => '2026-09-30'];
        $this->actingAs($president)->post(route('monthly-fees.store'), $payload)->assertSessionHasNoErrors();
        $this->post(route('monthly-fees.store'), $payload)->assertSessionHasNoErrors();
        Mail::assertQueued(RecordActivityMail::class, 2);
        foreach ($owners as $owner) {
            Mail::assertQueued(RecordActivityMail::class, fn ($mail) => $mail->hasTo($owner->email) && $mail->details['Amount'] === '500.00');
        }
        $id = DB::table('tbl_monthly_fee')->value('id');
        $this->patch(route('monthly-fees.update', $id), ['status' => 'paid'])->assertSessionHasNoErrors();
        $this->patch(route('monthly-fees.update', $id), ['status' => 'paid'])->assertSessionHasNoErrors();
        Mail::assertQueued(RecordActivityMail::class, 3);
    }

    public function test_job_notifications_target_only_assignee_and_requester(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create(['role' => 'homeowner']);
        $technician = User::factory()->create(['role' => 'maintenance']);
        ModuleAccess::ensureFor($admin);
        $complaintId = DB::table('complaints')->insertGetId([
            'complaint_no' => 'MC-EMAIL', 'requester_id' => $owner->id, 'title' => 'Repair',
            'location' => 'Lobby', 'description' => 'Leak', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($admin)->post(route('jobs.store'), [
            'complaint_id' => $complaintId, 'technician_type' => 'plumbing',
            'instructions' => 'Repair pipe', 'scheduled_date' => now()->toDateString(),
        ])->assertSessionHasNoErrors();
        Mail::assertQueued(RecordActivityMail::class, 3);
        foreach ([$owner, $technician] as $recipient) {
            Mail::assertQueued(RecordActivityMail::class, fn ($mail) => $mail->module === 'Job Orders' && $mail->hasTo($recipient->email));
        }
        Mail::assertNotQueued(RecordActivityMail::class, fn ($mail) => $mail->hasTo($admin->email));
    }
}
