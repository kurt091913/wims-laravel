<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ModuleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventoryReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_inventory_reports_support_daily_weekly_and_monthly_views(): void
    {
        $user=User::factory()->create(['role'=>'admin']);
        ModuleAccess::ensureFor($user);
        $category=DB::table('categories')->insertGetId(['type'=>'inventory','name'=>'Nails','created_at'=>now(),'updated_at'=>now()]);
        $item=DB::table('inventory_items')->insertGetId(['category_id'=>$category,'sku'=>'NAI-0001','name'=>'Nails','brand'=>'Test','unit'=>'box','quantity'=>12,'reorder_level'=>4,'unit_cost'=>50,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('stock_transactions')->insert(['reference_no'=>'STK-REPORT-1','item_id'=>$item,'transaction_type'=>'receive','quantity'=>4,'unit_cost'=>50,'remarks'=>'Delivery','performed_by'=>$user->id,'created_at'=>'2026-09-21 09:00:00','updated_at'=>'2026-09-21 09:00:00']);

        foreach (['daily'=>'2026-09-21','weekly'=>'2026-09-21','monthly'=>'2026-09'] as $period => $date) {
            $this->actingAs($user)->get(route('reports.index',['period'=>$period,'report_date'=>$date]))
                ->assertOk()->assertSee('Inventory '.ucfirst($period).' Report')->assertSee('STK-REPORT-1');
        }
    }

    public function test_inventory_report_exports_pdf_and_excel(): void
    {
        $user=User::factory()->create(['role'=>'admin']);
        ModuleAccess::ensureFor($user);

        $this->actingAs($user)->get(route('reports.export',['format'=>'pdf','period'=>'daily','report_date'=>'2026-09-21']))
            ->assertOk()->assertHeader('content-type','application/pdf')->assertSee('%PDF-1.4',false);
        $this->actingAs($user)->get(route('reports.export',['format'=>'excel','period'=>'daily','report_date'=>'2026-09-21']))
            ->assertOk()->assertHeader('content-type','application/vnd.ms-excel; charset=UTF-8')->assertSee('Inventory Daily Report',false);
    }

    public function test_maintenance_report_uses_the_reports_ui_and_exports(): void
    {
        $admin=User::factory()->create(['role'=>'admin']);
        $technician=User::factory()->create(['role'=>'maintenance']);
        ModuleAccess::ensureFor($admin);
        DB::table('job_orders')->insert(['job_no'=>'JO-REPORT-1','assigned_to'=>$technician->id,'assigned_by'=>$admin->id,'title'=>'Repair gate','scheduled_date'=>'2026-09-21','status'=>'completed','labor_cost'=>300,'created_at'=>'2026-09-21 09:00:00','updated_at'=>'2026-09-21 10:00:00','completed_at'=>'2026-09-21 10:00:00']);

        $this->actingAs($admin)->get(route('reports.index',['report'=>'maintenance','period'=>'daily','report_date'=>'2026-09-21']))
            ->assertOk()->assertSee('Maintenance Daily Report')->assertSee('JO-REPORT-1')->assertSee('Inventory Report');
        $this->actingAs($admin)->get(route('reports.export',['format'=>'excel','report'=>'maintenance','period'=>'daily','report_date'=>'2026-09-21']))
            ->assertOk()->assertSee('Maintenance Daily Report',false);
    }
}
