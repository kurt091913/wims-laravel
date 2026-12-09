<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ModuleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LostAndFoundTest extends TestCase
{
    use RefreshDatabase;

    public function test_homeowners_and_presidents_can_post_and_reply_while_admin_can_moderate(): void
    {
        $homeowner = User::factory()->create(['role' => 'homeowner']);
        $president = User::factory()->create(['role' => 'president']);
        $admin = User::factory()->create(['role' => 'admin']);
        ModuleAccess::ensureFor($homeowner);
        ModuleAccess::ensureFor($president);
        ModuleAccess::ensureFor($admin);

        $this->actingAs($president)->post(route('lost-and-found.store'), [
            'type' => 'lost', 'title' => 'Black wallet', 'description' => 'Lost near the lobby.', 'unit_no' => 'A-101',
        ])->assertRedirect();
        $postId = DB::table('lost_found_posts')->value('id');
        $this->actingAs($homeowner)->post(route('lost-and-found.comments.store', $postId), ['message' => 'I will check the front desk.'])->assertRedirect();
        $this->actingAs($admin)->patch(route('lost-and-found.moderate', $postId), ['status' => 'hidden'])->assertRedirect();

        $this->assertDatabaseHas('lost_found_posts', ['id' => $postId, 'status' => 'hidden', 'created_by' => $president->id]);
        $this->assertDatabaseHas('lost_found_comments', ['post_id' => $postId, 'user_id' => $homeowner->id]);
        $this->assertTrue($president->canAccess('lost_and_found'));
    }
}
