<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ModuleNotificationCounts;
use App\Support\ModuleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ModuleNotificationBadgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_module_badges_count_new_activity_and_clear_when_the_section_is_opened(): void
    {
        $homeowner = User::factory()->create(['role' => 'homeowner', 'created_at' => now()->subMinute()]);
        $publisher = User::factory()->create(['role' => 'admin']);
        ModuleAccess::ensureFor($homeowner);

        DB::table('announcements')->insert([
            'title' => 'Water interruption', 'message' => 'Water will be off at noon.', 'created_by' => $publisher->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $postId = DB::table('lost_found_posts')->insertGetId([
            'type' => 'found', 'title' => 'Keys', 'description' => 'Keys at the lobby.', 'status' => 'active', 'created_by' => $publisher->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('lost_found_comments')->insert([
            'post_id' => $postId, 'user_id' => $publisher->id, 'message' => 'Please message the concierge.',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $notifications = app(ModuleNotificationCounts::class);
        $this->assertSame(['announcements' => 1, 'lost_and_found' => 2], $notifications->for($homeowner));

        $this->actingAs($homeowner)->get(route('announcements.index'))
            ->assertOk();
        $this->assertSame(0, $notifications->for($homeowner)['announcements']);
        $this->assertSame(2, $notifications->for($homeowner)['lost_and_found']);

        $this->actingAs($homeowner)->get(route('lost-and-found.index'))->assertOk();
        $this->assertSame(0, $notifications->for($homeowner)['lost_and_found']);
    }
}
