<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ModuleNotificationCounts
{
    public function for(User $user): array
    {
        if (! $this->hasReadTracking()) {
            return ['announcements' => 0, 'lost_and_found' => 0];
        }

        $readAt = DB::table('module_notification_reads')
            ->where('user_id', $user->id)
            ->pluck('last_read_at', 'module');

        return [
            'announcements' => $this->announcements($user, $readAt->get('announcements')),
            'lost_and_found' => $this->lostAndFound($user, $readAt->get('lost_and_found')),
        ];
    }

    public function markAsRead(User $user, string $module): void
    {
        if (! $this->hasReadTracking() || ! in_array($module, ['announcements', 'lost_and_found'], true)) {
            return;
        }

        DB::table('module_notification_reads')->updateOrInsert(
            ['user_id' => $user->id, 'module' => $module],
            ['last_read_at' => now(), 'updated_at' => now(), 'created_at' => now()]
        );
    }

    private function announcements(User $user, mixed $lastReadAt): int
    {
        $query = DB::table('announcements as a')
            ->where('a.created_by', '<>', $user->id)
            ->where('a.created_at', '>', $this->cutoff($user, $lastReadAt));

        if ($user->hasRole('president')) {
            $query->where('a.building_id', $this->buildingId($user));
        } elseif ($user->hasRole('homeowner')) {
            $query->where(function ($builder) use ($user): void {
                $builder->whereNull('a.building_id');
                if ($buildingId = $this->buildingId($user)) {
                    $builder->orWhere('a.building_id', $buildingId);
                }
            });
        }

        return $query->count();
    }

    private function lostAndFound(User $user, mixed $lastReadAt): int
    {
        $cutoff = $this->cutoff($user, $lastReadAt);
        $posts = DB::table('lost_found_posts as p')
            ->where('p.created_by', '<>', $user->id)
            ->where('p.created_at', '>', $cutoff);
        $comments = DB::table('lost_found_comments as c')
            ->join('lost_found_posts as p', 'p.id', '=', 'c.post_id')
            ->where('c.user_id', '<>', $user->id)
            ->where('c.created_at', '>', $cutoff);

        if (! $user->hasRole('admin')) {
            $posts->where('p.status', '<>', 'hidden');
            $comments->where('p.status', '<>', 'hidden');
        }

        return $posts->count() + $comments->count();
    }

    private function cutoff(User $user, mixed $lastReadAt): mixed
    {
        return $lastReadAt ?? $user->created_at ?? now();
    }

    private function buildingId(User $user): ?int
    {
        if ($user->hasRole('president')) {
            return DB::table('residential_buildings')->where('president_id', $user->id)->value('id');
        }

        if ($user->hasRole('homeowner')) {
            return DB::table('users as u')->join('building_rooms as r', 'r.id', '=', 'u.room_id')
                ->join('building_floors as f', 'f.id', '=', 'r.floor_id')
                ->where('u.id', $user->id)
                ->value('f.building_id');
        }

        return null;
    }

    private function hasReadTracking(): bool
    {
        return Schema::hasTable('module_notification_reads');
    }
}
