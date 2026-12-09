<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LostAndFoundController extends Controller
{
    public function index(Request $request)
    {
        app(\App\Services\ModuleNotificationCounts::class)->markAsRead($request->user(), 'lost_and_found');
        $filters = $request->validate([
            'type' => ['nullable', Rule::in(['lost', 'found'])],
            'status' => ['nullable', Rule::in(['active', 'resolved', 'hidden'])],
            'search' => 'nullable|string|max:255',
        ]);
        $query = DB::table('lost_found_posts as p')->join('users as u', 'u.id', '=', 'p.created_by')
            ->select('p.*', 'u.name as author', 'u.role as author_role')
            ->addSelect(['photo_id' => DB::table('tbl_evidence as e')->select('e.id')->where('e.record_type', 'lost_found_post')->whereColumn('e.record_id', 'p.id')->latest('e.id')->limit(1)])
            ->when($filters['type'] ?? null, fn ($builder, $type) => $builder->where('p.type', $type))
            ->when($filters['status'] ?? null, fn ($builder, $status) => $builder->where('p.status', $status));

        if (! $request->user()->hasRole('admin')) {
            $query->where('p.status', '<>', 'hidden');
        }
        if (($filters['search'] ?? '') !== '') {
            $search = trim($filters['search']);
            $query->where(fn ($builder) => $builder->where('p.title', 'like', "%{$search}%")
                ->orWhere('p.description', 'like', "%{$search}%")
                ->orWhere('p.unit_no', 'like', "%{$search}%")
                ->orWhere('p.area', 'like', "%{$search}%"));
        }

        $posts = $query->latest('p.id')->paginate(10)->withQueryString();
        $comments = DB::table('lost_found_comments as c')->join('users as u', 'u.id', '=', 'c.user_id')
            ->whereIn('c.post_id', $posts->pluck('id'))->select('c.*', 'u.name as author')->orderBy('c.id')->get()->groupBy('post_id');
        $posts->getCollection()->each(fn ($post) => $post->comments = $comments->get($post->id, collect()));

        return view('lost-and-found.index', compact('posts'));
    }

    public function store(Request $request)
    {
        $this->ensureParticipant($request);
        $data = $request->validate([
            'type' => ['required', Rule::in(['lost', 'found'])],
            'title' => 'required|string|max:150',
            'description' => 'required|string|max:3000',
            'unit_no' => 'nullable|string|max:30',
            'area' => 'nullable|string|max:120',
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
        ], ['photo.max' => 'Photo evidence must not exceed 5 MB.']);
        $photo = $request->file('photo');
        unset($data['photo']);

        DB::transaction(function () use ($data, $photo, $request): void {
            $id = DB::table('lost_found_posts')->insertGetId($data + [
                'status' => 'active',
                'created_by' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($photo) $this->storePhoto($photo, $id, $request->user()->id);
        });

        return back()->with('success', 'Lost & Found post published to the community.');
    }

    public function comment(Request $request, int $post)
    {
        $this->ensureParticipant($request);
        $data = $request->validate(['message' => 'required|string|max:1500']);
        abort_unless(DB::table('lost_found_posts')->where('id', $post)->where('status', 'active')->exists(), 404);
        DB::table('lost_found_comments')->insert($data + ['post_id' => $post, 'user_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('success', 'Comment added.');
    }

    public function resolve(Request $request, int $post)
    {
        $this->ensureParticipant($request);
        $record = DB::table('lost_found_posts')->find($post);
        abort_unless($record, 404);
        abort_unless($request->user()->hasRole('admin') || (int) $record->created_by === $request->user()->id, 403);
        DB::table('lost_found_posts')->where('id', $post)->update(['status' => 'resolved', 'resolved_by' => $request->user()->id, 'resolved_at' => now(), 'updated_at' => now()]);
        return back()->with('success', 'Post marked as resolved.');
    }

    public function moderate(Request $request, int $post)
    {
        $status = $request->validate(['status' => ['required', Rule::in(['active', 'hidden'])]])['status'];
        abort_unless(DB::table('lost_found_posts')->where('id', $post)->exists(), 404);
        DB::table('lost_found_posts')->where('id', $post)->update(['status' => $status, 'updated_at' => now()]);
        return back()->with('success', $status === 'hidden' ? 'Post hidden from the community.' : 'Post restored to the community.');
    }

    private function ensureParticipant(Request $request): void
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('admin', 'homeowner', 'president'), 403);
    }

    private function storePhoto($photo, int $postId, int $userId): void
    {
        $name = preg_replace('/[\x00-\x1F\x7F]/', '', basename($photo->getClientOriginalName())) ?: 'lost-found-photo';
        DB::table('tbl_evidence')->insert([
            'record_type' => 'lost_found_post', 'record_id' => $postId, 'uploaded_by' => $userId,
            'original_name' => $name, 'mime_type' => $photo->getMimeType(), 'file_size' => $photo->getSize(), 'file_data' => $photo->get(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
