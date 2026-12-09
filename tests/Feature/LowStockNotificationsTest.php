<?php

namespace Tests\Feature;

use App\Mail\RecordActivityMail;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LowStockNotificationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Isolate inventory dependencies from unrelated MySQL-only legacy migrations.
        foreach (['0001_01_01_000000_create_users_table.php', '2026_06_20_000001_create_wims_tables.php', '2026_08_21_000001_create_access_neighbourhood_and_monthly_fee_tables.php', '2026_10_18_000001_add_request_token_to_stock_transactions.php', '2026_11_01_000001_add_inventory_stock_in_and_requester_fields.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        Schema::table('inventory_items', fn ($table) => $table->string('brand')->nullable());
        Mail::fake();
    }

    public function test_threshold_crossing_targets_only_active_admins_and_rearms_after_restock(): void
    {
        $actor = User::factory()->create(['role' => 'inventory']);
        $recipient = User::factory()->create(['role' => 'admin']);
        User::factory()->create(['role' => 'admin', 'is_active' => false]);
        User::factory()->create(['role' => 'admin', 'email' => 'invalid']);
        $inventoryUser = User::factory()->create(['role' => 'inventory']);
        $id = DB::table('inventory_items')->insertGetId([
            'sku' => 'CEM-0001', 'name' => 'Cement', 'unit' => 'bags', 'quantity' => 12, 'reorder_level' => 10,
        ]);
        $transact = fn ($type, $quantity) => app(StockService::class)->transact([
            'item_id' => $id, 'transaction_type' => $type, 'quantity' => $quantity,
        ], $actor->id);
        $transact('issue', 2);
        Mail::assertQueued(RecordActivityMail::class, 1);
        Mail::assertQueued(RecordActivityMail::class, fn ($mail) => $mail->hasTo($recipient->email)
            && $mail->activity === 'Under Stocks' && $mail->details['Current stock'] === '10.00 bags' && $mail->afterCommit === true
            && str_contains($mail->render(), 'arrange replenishment'));
        Mail::assertNotQueued(RecordActivityMail::class, fn ($mail) => $mail->hasTo($inventoryUser->email));
        $transact('adjust_out', 1);
        $transact('issue', 2);
        $transact('return', 1);
        Mail::assertQueued(RecordActivityMail::class, 1);
        $transact('receive', 3);
        $transact('issue', 1);
        Mail::assertQueued(RecordActivityMail::class, 2);
        $this->assertDatabaseHas('inventory_items', ['id' => $id, 'quantity' => 10]);
    }

    public function test_out_of_stock_notifies_admin_when_reorder_level_is_zero(): void
    {
        $user = User::factory()->create(['role' => 'inventory']);
        $admin = User::factory()->create(['role' => 'admin']);
        $id = DB::table('inventory_items')->insertGetId([
            'sku' => 'NAI-0001', 'name' => 'Nails', 'unit' => 'box', 'quantity' => 1, 'reorder_level' => 0,
        ]);

        app(StockService::class)->transact([
            'item_id' => $id, 'transaction_type' => 'issue', 'quantity' => 1,
        ], $user->id);

        Mail::assertQueued(RecordActivityMail::class, 1);
        Mail::assertQueued(RecordActivityMail::class, fn ($mail) => $mail->hasTo($admin->email)
            && $mail->activity === 'Out of Stock' && $mail->details['Current stock'] === '0.00 box');
    }
}

