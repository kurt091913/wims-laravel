<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ModuleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HomeownerDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_community_totals_and_only_the_homeowners_records(): void
    {
        $owner = User::factory()->create(['role' => 'homeowner']);
        $other = User::factory()->create(['role' => 'homeowner']);
        $president = User::factory()->create(['role' => 'president']);
        ModuleAccess::ensureFor($owner);
        DB::table('user_access')->where('user_id', $owner->id)->update(['dashboard' => false]);

        foreach ([[$owner, 'paid', 500, '2026-07-01'], [$other, 'paid', 700, '2026-07-01'], [$owner, 'unpaid', 200, '2026-08-01'], [$owner, 'overdue', 100, '2026-09-01'], [$other, 'unpaid', 900, '2026-08-01']] as [$user, $status, $amount, $month]) {
            DB::table('tbl_monthly_fee')->insert(['user_id' => $user->id, 'billing_month' => $month, 'amount' => $amount, 'due_date' => $month, 'status' => $status, 'recorded_by' => $president->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('president_activities')->insert(['title' => 'Cleanup', 'activity_date' => '2026-09-01', 'cost' => 250, 'created_by' => $president->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('announcements')->insert(['title'=>'Community meeting','message'=>'Saturday at 9 AM.','created_by'=>$president->id,'created_at'=>now(),'updated_at'=>now()]);
        foreach (['tbl_neigbor_complaint', 'complaints'] as $table) {
            foreach ([$owner, $other] as $user) {
                DB::table($table)->insert(['complaint_no' => 'REF-'.$user->id, 'requester_id' => $user->id, 'title' => $user->id === $owner->id ? 'My issue' : 'Private other issue', 'location' => 'Block A', 'description' => 'Details', 'status' => 'submitted', 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        $this->assertSame('dashboard', ModuleAccess::firstRoute($owner));
        $this->actingAs($owner)->get(route('dashboard', ['requester_id' => $other->id]))
            ->assertOk()->assertViewIs('homeowner.dashboard')
            ->assertViewHas('collected', 1200.0)->assertViewHas('activityCosts', 250.0)
            ->assertViewHas('availableFunds', 950.0)->assertViewHas('pendingFees', 300.0)
            ->assertSee('Announcements')->assertSee('Community meeting')->assertSee('My Submitted Complaints')->assertSee('My Maintenance Complaints')
            ->assertSee('My issue')->assertDontSee('Private other issue');
        $this->actingAs($owner)->get(route('complaints.index'))->assertOk()->assertSee('Decline');
        $this->actingAs($owner)->get(route('neighbourhood-complaints.index'))->assertOk()->assertSee('Decline');
    }

    public function test_empty_dashboard_displays_zero_totals_and_empty_lists(): void
    {
        $owner = User::factory()->create(['role' => 'homeowner']);
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()
            ->assertSee('₱0.00')->assertSee('No submitted homeowner complaints yet.')
            ->assertSee('No maintenance complaints yet.');
    }

    public function test_homeowner_can_decline_only_their_submitted_maintenance_complaint_without_a_job_order(): void
    {
        $owner=User::factory()->create(['role'=>'homeowner']);
        $otherOwner=User::factory()->create(['role'=>'homeowner']);
        $admin=User::factory()->create(['role'=>'admin']);
        $technician=User::factory()->create(['role'=>'maintenance']);
        ModuleAccess::ensureFor($owner);
        $complaintId=DB::table('complaints')->insertGetId([
            'complaint_no'=>'MC-DECLINE-ALLOWED','requester_id'=>$owner->id,'title'=>'Maintenance complaint',
            'location'=>'A-101','description'=>'Issue no longer needs service','status'=>'submitted','created_at'=>now(),'updated_at'=>now(),
        ]);
        $jobComplaintId=DB::table('complaints')->insertGetId([
            'complaint_no'=>'MC-DECLINE-JOB','requester_id'=>$owner->id,'title'=>'Maintenance complaint',
            'location'=>'A-102','description'=>'Already assigned','status'=>'submitted','created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('job_orders')->insert([
            'job_no'=>'JO-DECLINE-JOB','complaint_id'=>$jobComplaintId,'assigned_to'=>$technician->id,'assigned_by'=>$admin->id,
            'title'=>'Maintenance - A-102','status'=>'assigned','created_at'=>now(),'updated_at'=>now(),
        ]);
        $otherComplaintId=DB::table('complaints')->insertGetId([
            'complaint_no'=>'MC-DECLINE-OTHER','requester_id'=>$otherOwner->id,'title'=>'Maintenance complaint',
            'location'=>'B-101','description'=>'Not this homeowner\'s complaint','status'=>'submitted','created_at'=>now(),'updated_at'=>now(),
        ]);

        $this->actingAs($owner)->patch(route('complaints.decline',$complaintId))->assertRedirect();
        $this->assertDatabaseHas('complaints',['id'=>$complaintId,'status'=>'declined']);
        $this->actingAs($owner)->patch(route('complaints.decline',$jobComplaintId))->assertSessionHasErrors('complaint');
        $this->assertDatabaseHas('complaints',['id'=>$jobComplaintId,'status'=>'submitted']);
        $this->actingAs($owner)->patch(route('complaints.decline',$otherComplaintId))->assertForbidden();
    }

    public function test_homeowner_can_decline_only_their_ongoing_submitted_complaint(): void
    {
        $owner=User::factory()->create(['role'=>'homeowner']);
        $otherOwner=User::factory()->create(['role'=>'homeowner']);
        ModuleAccess::ensureFor($owner);
        $complaintId=DB::table('tbl_neigbor_complaint')->insertGetId([
            'complaint_no'=>'NC-DECLINE-ALLOWED','requester_id'=>$owner->id,'title'=>'Homeowner complaint',
            'location'=>'A-101','description'=>'Issue was resolved privately','status'=>'submitted','created_at'=>now(),'updated_at'=>now(),
        ]);
        $reviewedComplaintId=DB::table('tbl_neigbor_complaint')->insertGetId([
            'complaint_no'=>'NC-DECLINE-REVIEWED','requester_id'=>$owner->id,'title'=>'Homeowner complaint',
            'location'=>'A-102','description'=>'Already under review','status'=>'under_review','created_at'=>now(),'updated_at'=>now(),
        ]);
        $otherComplaintId=DB::table('tbl_neigbor_complaint')->insertGetId([
            'complaint_no'=>'NC-DECLINE-OTHER','requester_id'=>$otherOwner->id,'title'=>'Homeowner complaint',
            'location'=>'B-101','description'=>'Not this homeowner\'s complaint','status'=>'submitted','created_at'=>now(),'updated_at'=>now(),
        ]);

        $this->actingAs($owner)->patch(route('neighbourhood-complaints.decline',$complaintId))->assertRedirect();
        $this->assertDatabaseHas('tbl_neigbor_complaint',['id'=>$complaintId,'status'=>'declined','review_notes'=>'Declined by homeowner.']);
        $this->actingAs($owner)->patch(route('neighbourhood-complaints.decline',$reviewedComplaintId))->assertSessionHasErrors('complaint');
        $this->actingAs($owner)->patch(route('neighbourhood-complaints.decline',$otherComplaintId))->assertForbidden();
    }
}
