<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ModuleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ModuleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_access_matches_requested_matrix(): void
    {
        $expected = [
            'admin' => [true,true,true,true,true,true,true,true,true,true,true,true,true],
            'president' => [false,false,true,false,false,false,true,true,true,true,false,false,false],
            'homeowner' => [true,true,true,false,false,false,true,false,true,true,false,true,true],
            'maintenance' => [false,false,false,true,false,false,false,false,false,false,false,false,false],
            'inventory' => [false,false,false,false,true,false,false,false,false,false,false,false,false],
        ];

        foreach ($expected as $role => $flags) {
            $user=User::factory()->create(['role'=>$role]);
            $access=ModuleAccess::ensureFor($user);
            $this->assertSame($flags,array_map(fn($key)=>(bool)$access->{$key},ModuleAccess::keys()));
        }
    }

    public function test_access_cannot_be_updated_manually(): void
    {
        $admin=User::factory()->create(['role'=>'admin']); ModuleAccess::ensureFor($admin);
        $homeowner=User::factory()->create(['role'=>'homeowner']); ModuleAccess::ensureFor($homeowner);

        $this->actingAs($admin)->patch(route('users.access.update',$homeowner),['dashboard'=>1,'monthly_fee'=>1])->assertForbidden();
        $access=DB::table('user_access')->where('user_id',$homeowner->id)->first();
        $this->assertTrue((bool)$access->dashboard);
        $this->assertTrue((bool)$access->neighbourhood_complaint);
        $this->assertTrue((bool)$access->monthly_fee);
    }

    public function test_administrator_is_view_only_and_president_receives_homeowners_fee_access(): void
    {
        $admin=User::factory()->create(['role'=>'admin']);
        $president=User::factory()->create(['role'=>'president']);
        ModuleAccess::ensureFor($admin);
        ModuleAccess::ensureFor($president);

        $this->actingAs($admin)->get(route('monthly-fees.index'))->assertOk();
        $this->actingAs($president)->get(route('monthly-fees.index'))->assertOk();
        $this->assertTrue($admin->canAccess('monthly_fee'));
        $this->assertTrue($president->canAccess('monthly_fee'));
    }

    public function test_user_list_shows_assigned_building_without_module_access_columns(): void
    {
        $admin=User::factory()->create(['role'=>'admin']);
        $president=User::factory()->create(['role'=>'president']);
        ModuleAccess::ensureFor($admin);
        ModuleAccess::ensureFor($president);
        DB::table('residential_buildings')->insert([
            'name'=>'Tower A',
            'president_id'=>$president->id,
            'created_at'=>now(),
            'updated_at'=>now(),
        ]);

        $this->actingAs($admin)->get(route('users.index'))
            ->assertOk()
            ->assertSee('Assigned Building')
            ->assertSee('Tower A')
            ->assertDontSee('<th class="text-center">Dashboard</th>',false);
    }

    public function test_required_access_overrides_existing_denials_and_cannot_be_removed(): void
    {
        foreach (['admin', 'president'] as $role) {
            $user=User::factory()->create(['role'=>$role]);
            ModuleAccess::ensureFor($user);
            DB::table('user_access')->where('user_id',$user->id)->update(array_fill_keys(ModuleAccess::keys(),false));

            $this->actingAs($user)->get(route($role === 'admin' ? 'users.index' : 'announcements.index'))->assertOk();
            foreach (ModuleAccess::requiredFor($role) as $module => $enabled) {
                $this->assertTrue($user->canAccess($module));
            }

            $this->actingAs($user)->patch(route('users.access.update',$user),[])->assertForbidden();
            $saved=DB::table('user_access')->where('user_id',$user->id)->first();
            foreach (ModuleAccess::requiredFor($role) as $module => $enabled) {
                $this->assertTrue($user->canAccess($module));
            }

            $this->actingAs($user)->patch(route('users.update',$user),[
                'name'=>$user->name,'email'=>$user->email,'role'=>$role,'access_present'=>1,
            ])->assertRedirect();
            $saved=DB::table('user_access')->where('user_id',$user->id)->first();
            foreach (ModuleAccess::requiredFor($role) as $module => $enabled) {
                $this->assertTrue($user->canAccess($module));
            }
        }
    }

    public function test_homeowner_can_submit_neighbourhood_complaint(): void
    {
        $user=User::factory()->create(['role'=>'homeowner']); ModuleAccess::ensureFor($user);
        $this->actingAs($user)->post(route('neighbourhood-complaints.store'),['location'=>'Block A','description'=>'Loud noise after midnight.'])->assertRedirect();
        $this->assertDatabaseHas('tbl_neigbor_complaint',['requester_id'=>$user->id,'location'=>'Block A','description'=>'Loud noise after midnight.']);
    }

    public function test_president_manages_fees_while_admin_cannot_change_them(): void
    {
        $president=User::factory()->create(['role'=>'president']); ModuleAccess::ensureFor($president);
        $homeowner=User::factory()->create(['role'=>'homeowner']); ModuleAccess::ensureFor($homeowner);
        $admin=User::factory()->create(['role'=>'admin']); ModuleAccess::ensureFor($admin);
        $this->actingAs($president)->get(route('users.index'))->assertOk();
        $this->actingAs($president)->post(route('monthly-fees.store'),['billing_month'=>'2026-08','amount'=>'500.00','due_date'=>'2026-08-31'])->assertRedirect();
        $this->actingAs($admin)->post(route('monthly-fees.store'),['billing_month'=>'2026-09','amount'=>'500.00','due_date'=>'2026-09-30'])->assertForbidden();
        $this->assertDatabaseHas('tbl_monthly_fee',['user_id'=>$homeowner->id,'billing_month'=>'2026-08-01','amount'=>500]);
    }

    public function test_president_can_disable_homeowners_and_view_their_complaints(): void
    {
        $president=User::factory()->create(['role'=>'president']);
        $homeowner=User::factory()->create(['role'=>'homeowner']);
        ModuleAccess::ensureFor($president);
        ModuleAccess::ensureFor($homeowner);
        DB::table('tbl_neigbor_complaint')->insert([
            'complaint_no'=>'NC-PRESIDENT', 'requester_id'=>$homeowner->id, 'title'=>'Noise', 'location'=>'A-101', 'description'=>'Noise after midnight.',
            'created_at'=>now(), 'updated_at'=>now(),
        ]);

        $this->actingAs($president)->get(route('neighbourhood-complaints.index'))->assertOk()->assertSee('NC-PRESIDENT');
        $this->patch(route('users.status.toggle',$homeowner))->assertRedirect();
        $this->assertFalse((bool)$homeowner->fresh()->is_active);
        $this->actingAs($president)->get(route('users.index'))->assertOk()->assertSee('Disabled')->assertDontSee('Add New Account');
    }
}
