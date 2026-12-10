<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MonthlyFeeBillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_homeowners_fee_does_not_collect_notes(): void
    {
        $president = User::factory()->create(['role' => 'president']);
        $building = DB::table('residential_buildings')->insertGetId(['name' => 'Test building', 'president_id' => $president->id]);
        $floor = DB::table('building_floors')->insertGetId(['building_id' => $building, 'floor_number' => 1]);
        $room = DB::table('building_rooms')->insertGetId(['floor_id' => $floor, 'room_no' => '101']);
        $homeowner = User::factory()->create(['role' => 'homeowner', 'room_id' => $room, 'unit_no' => '101']);
        $page = $this->actingAs($president)->get(route('monthly-fees.index'))->assertOk();
        $document = new \DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $xpath = new \DOMXPath($document);
        $creationForm = '//form[@action="'.route('monthly-fees.store').'" and .//input[@name="billing_month"]]';

        $this->assertSame(1, $xpath->query($creationForm)->length);
        $this->assertSame(0, $xpath->query($creationForm.'//*[@name="notes"]')->length);

        $this->post(route('monthly-fees.store'), [
            'category' => 'monthly_due',
            'billing_month' => '2026-09',
            'amount' => 500,
            'due_date' => '2026-09-30',
            'notes' => 'Legacy form value',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tbl_monthly_fee', [
            'user_id' => $homeowner->id,
            'billing_month' => '2026-09-01',
            'notes' => null,
        ]);
    }

    public function test_president_bills_all_homeowners_and_preserves_existing_bills(): void
    {
        $president=User::factory()->create(['role'=>'president']);
        $first=User::factory()->create(['role'=>'homeowner','unit_no'=>null]);
        $second=User::factory()->create(['role'=>'homeowner','is_active'=>false]);
        $staff=User::factory()->create(['role'=>'maintenance','unit_no'=>'A-1']);
        $payload=['billing_month'=>'2026-09','amount'=>500,'due_date'=>'2026-09-30','notes'=>'Monthly dues','user_id'=>$first->id];

        $this->actingAs($president)->post(route('monthly-fees.store'),$payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('tbl_monthly_fee',2);
        foreach([$first,$second] as $homeowner){
            $this->assertDatabaseHas('tbl_monthly_fee',['user_id'=>$homeowner->id,'billing_month'=>'2026-09-01','amount'=>500,'due_date'=>'2026-09-30','status'=>'unpaid','recorded_by'=>$president->id]);
        }
        $this->assertDatabaseMissing('tbl_monthly_fee',['user_id'=>$staff->id]);
        DB::table('tbl_monthly_fee')->where('user_id',$first->id)->update(['status'=>'paid','paid_at'=>now()]);
        $third=User::factory()->create(['role'=>'homeowner']);
        $this->post(route('monthly-fees.store'),array_replace($payload,['amount'=>700]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('tbl_monthly_fee',3);
        $this->assertDatabaseHas('tbl_monthly_fee',['user_id'=>$first->id,'status'=>'paid','amount'=>500]);
        $this->assertDatabaseHas('tbl_monthly_fee',['user_id'=>$second->id,'status'=>'unpaid','amount'=>500]);
        $this->assertDatabaseHas('tbl_monthly_fee',['user_id'=>$third->id,'status'=>'unpaid','amount'=>700]);
    }

    public function test_president_gets_validation_error_when_no_homeowners_exist(): void
    {
        $president=User::factory()->create(['role'=>'president']);
        $this->actingAs($president)->post(route('monthly-fees.store'),[
            'billing_month'=>'2026-09','amount'=>500,'due_date'=>'2026-09-30',
        ])->assertSessionHasErrors('billing_month');
        $this->assertDatabaseCount('tbl_monthly_fee',0);
    }

    public function test_president_can_edit_a_saved_fee_before_a_payment_is_submitted(): void
    {
        $president=User::factory()->create(['role'=>'president']);
        $homeowner=User::factory()->create(['role'=>'homeowner']);
        $feeId=DB::table('tbl_monthly_fee')->insertGetId([
            'user_id'=>$homeowner->id, 'category'=>'monthly_due', 'billing_month'=>'2026-09-01', 'amount'=>500,
            'due_date'=>'2026-09-30', 'status'=>'unpaid', 'notes'=>'Original note', 'recorded_by'=>$president->id,
            'created_at'=>now(), 'updated_at'=>now(),
        ]);

        $this->actingAs($president)->patch(route('monthly-fees.update',$feeId),[
            'form_type'=>'monthly_fee_edit', 'category'=>'repair_fund', 'billing_month'=>'2026-10', 'amount'=>750,
            'due_date'=>'2026-10-31', 'notes'=>'Updated note',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('tbl_monthly_fee',[
            'id'=>$feeId, 'category'=>'repair_fund', 'billing_month'=>'2026-10-01', 'amount'=>750,
            'due_date'=>'2026-10-31', 'notes'=>'Updated note',
        ]);
    }
}
