<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ModuleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_receiving_a_quantity_once_does_not_double_the_stock_when_the_form_is_submitted_twice(): void
    {
        $user=User::factory()->create(['role'=>'inventory']);
        ModuleAccess::ensureFor($user);
        $category=DB::table('categories')->insertGetId(['type'=>'inventory','name'=>'Nails','created_at'=>now(),'updated_at'=>now()]);
        $item=DB::table('inventory_items')->insertGetId(['category_id'=>$category,'sku'=>'NAI-0001','name'=>'Nails','brand'=>'Test','unit'=>'box','quantity'=>0,'reorder_level'=>0,'unit_cost'=>0,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        $payload=['items'=>[['item_id'=>$item,'quantity'=>5]],'transaction_type'=>'receive','stocked_at'=>'2026-11-01T09:30','request_token'=>'550e8400-e29b-41d4-a716-446655440000'];

        $this->actingAs($user)->post(route('inventory.stock'),$payload)->assertRedirect();
        $this->post(route('inventory.stock'),$payload)->assertRedirect()->assertSessionHas('success','This stock transaction was already recorded.');

        $this->assertDatabaseHas('inventory_items',['id'=>$item,'quantity'=>5]);
        $this->assertSame(1,DB::table('stock_transactions')->where('item_id',$item)->count());
        $this->assertDatabaseHas('stock_transactions',['item_id'=>$item,'stocked_at'=>'2026-11-01 09:30:00']);
    }

    public function test_stock_out_request_requires_and_records_requester_details(): void
    {
        $user=User::factory()->create(['role'=>'inventory']);
        ModuleAccess::ensureFor($user);
        $category=DB::table('categories')->insertGetId(['type'=>'inventory','name'=>'Nails','created_at'=>now(),'updated_at'=>now()]);
        $item=DB::table('inventory_items')->insertGetId(['category_id'=>$category,'sku'=>'NAI-0002','name'=>'Nails','brand'=>'Test','unit'=>'box','quantity'=>5,'reorder_level'=>0,'unit_cost'=>0,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        $payload=['items'=>[['item_id'=>$item,'quantity'=>2]],'transaction_type'=>'issue','request_token'=>'550e8400-e29b-41d4-a716-446655440001'];

        $this->actingAs($user)->post(route('inventory.stock'),$payload)->assertSessionHasErrors(['requester_name','requester_department']);
        $this->post(route('inventory.stock'),$payload+['requester_name'=>'Ana Cruz','requester_department'=>'Maintenance'])->assertRedirect();

        $this->assertDatabaseHas('stock_transactions',['item_id'=>$item,'requester_name'=>'Ana Cruz','requester_department'=>'Maintenance']);
        $this->assertDatabaseHas('inventory_items',['id'=>$item,'quantity'=>3]);
    }

    public function test_one_stock_transaction_can_record_multiple_item_rows(): void
    {
        $user=User::factory()->create(['role'=>'inventory']);
        ModuleAccess::ensureFor($user);
        $category=DB::table('categories')->insertGetId(['type'=>'inventory','name'=>'Nails','created_at'=>now(),'updated_at'=>now()]);
        $first=DB::table('inventory_items')->insertGetId(['category_id'=>$category,'sku'=>'NAI-0004','name'=>'First item','brand'=>'Test','unit'=>'box','quantity'=>0,'reorder_level'=>0,'unit_cost'=>0,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        $second=DB::table('inventory_items')->insertGetId(['category_id'=>$category,'sku'=>'NAI-0005','name'=>'Second item','brand'=>'Test','unit'=>'pcs','quantity'=>0,'reorder_level'=>0,'unit_cost'=>0,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);

        $this->actingAs($user)->post(route('inventory.stock'),[
            'transaction_type'=>'receive',
            'stocked_at'=>'2026-11-01T09:30',
            'request_token'=>'550e8400-e29b-41d4-a716-446655440002',
            'items'=>[
                ['item_id'=>$first,'quantity'=>2],
                ['item_id'=>$second,'quantity'=>3],
            ],
        ])->assertRedirect()->assertSessionHas('success','Stock transactions recorded.');

        $this->assertDatabaseHas('inventory_items',['id'=>$first,'quantity'=>2]);
        $this->assertDatabaseHas('inventory_items',['id'=>$second,'quantity'=>3]);
        $this->assertSame(2,DB::table('stock_transactions')->count());
    }

    public function test_stock_transaction_form_rejects_hidden_return_and_adjustment_types(): void
    {
        $user=User::factory()->create(['role'=>'inventory']);
        ModuleAccess::ensureFor($user);
        $category=DB::table('categories')->insertGetId(['type'=>'inventory','name'=>'Nails','created_at'=>now(),'updated_at'=>now()]);
        $item=DB::table('inventory_items')->insertGetId(['category_id'=>$category,'sku'=>'NAI-0006','name'=>'Nails','brand'=>'Test','unit'=>'box','quantity'=>5,'reorder_level'=>0,'unit_cost'=>0,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);

        $this->actingAs($user)->post(route('inventory.stock'),[
            'transaction_type'=>'adjust_out', 'request_token'=>'550e8400-e29b-41d4-a716-446655440003',
            'items'=>[['item_id'=>$item,'quantity'=>1]],
        ])->assertSessionHasErrors('transaction_type');
        $this->assertDatabaseCount('stock_transactions',0);
    }

    public function test_inventory_list_uses_the_requested_stock_statuses(): void
    {
        $user=User::factory()->create(['role'=>'inventory']);
        ModuleAccess::ensureFor($user);
        $category=DB::table('categories')->insertGetId(['type'=>'inventory','name'=>'Nails','created_at'=>now(),'updated_at'=>now()]);
        DB::table('inventory_items')->insert([
            ['category_id'=>$category,'sku'=>'NAI-0003','name'=>'Empty box','brand'=>'Test','unit'=>'box','quantity'=>0,'reorder_level'=>5,'unit_cost'=>0,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()],
            ['category_id'=>$category,'sku'=>'NAI-0007','name'=>'Low box','brand'=>'Test','unit'=>'box','quantity'=>5,'reorder_level'=>5,'unit_cost'=>0,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()],
            ['category_id'=>$category,'sku'=>'NAI-0008','name'=>'Full box','brand'=>'Test','unit'=>'box','quantity'=>6,'reorder_level'=>5,'unit_cost'=>0,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()],
        ]);

        $this->actingAs($user)->get(route('inventory.index'))->assertOk()
            ->assertSee('Out of Stock')->assertSee('Under Stocks')->assertSee('On Stock');
    }
}
