@extends('layouts.app')
@section('title', 'Lost & Found Community')
@section('content')
<div class="lost-found-messenger card shadow-sm">
    <aside class="lost-found-sidebar">
        <div class="lost-found-sidebar-header">
            <div><h1 class="h4 mb-1">Community chat</h1><p class="small text-muted mb-0">Lost &amp; Found</p></div>
            <button class="btn btn-success btn-sm rounded-circle" type="button" data-bs-toggle="modal" data-bs-target="#createLostFoundPostModal" aria-label="Create a post"><x-button-icon name="plus" /></button>
        </div>
        <form method="get" action="{{ route('lost-and-found.index') }}" class="lost-found-filters">
            <label class="visually-hidden" for="lostFoundSearch">Search posts</label>
            <input class="form-control form-control-sm" id="lostFoundSearch" name="search" value="{{ request('search') }}" placeholder="Search conversations">
            <div class="row g-2 mt-0"><div class="col"><select class="form-select form-select-sm" name="type" aria-label="Post type"><option value="">All types</option><option value="lost" @selected(request('type') === 'lost')>Lost</option><option value="found" @selected(request('type') === 'found')>Found</option></select></div><div class="col"><select class="form-select form-select-sm" name="status" aria-label="Post status"><option value="">Active &amp; resolved</option><option value="active" @selected(request('status') === 'active')>Active</option><option value="resolved" @selected(request('status') === 'resolved')>Resolved</option>@if(auth()->user()->hasRole('admin'))<option value="hidden" @selected(request('status') === 'hidden')>Hidden</option>@endif</select></div></div>
            <button class="btn btn-link btn-sm px-0 mt-2 text-decoration-none">Apply filters</button>
        </form>
        <div class="lost-found-thread-list">
            @forelse($posts as $post)
                @php($preview = $post->comments->last()?->message ?? $post->description)
                <button class="lost-found-thread @if($loop->first) active @endif" type="button" data-chat-thread="{{ $post->id }}"><span class="lost-found-avatar">{{ strtoupper(substr($post->author, 0, 1)) }}</span><span class="flex-grow-1 overflow-hidden"><span class="d-flex justify-content-between gap-2"><strong class="text-truncate">{{ $post->title }}</strong><small>{{ \Illuminate\Support\Carbon::parse($post->created_at)->format('M j') }}</small></span><span class="d-block text-truncate small text-muted">{{ $preview }}</span></span></button>
            @empty
                <div class="text-muted small p-4 text-center">No conversations found.</div>
            @endforelse
        </div>
    </aside>

    <section class="lost-found-chat-panel">
        @forelse($posts as $post)
            @php($typeClass = $post->type === 'lost' ? 'text-bg-warning' : 'text-bg-success')
            @php($statusClass = match($post->status) {'active'=>'badge-status-progress','resolved'=>'badge-status-completed','hidden'=>'badge-status-cancelled',default=>'badge-status-default'})
            <article class="lost-found-chat-thread @if(!$loop->first) d-none @endif" data-chat-pane="{{ $post->id }}">
                <header class="lost-found-chat-header"><div class="d-flex gap-2 align-items-center overflow-hidden"><span class="lost-found-avatar">{{ strtoupper(substr($post->author, 0, 1)) }}</span><div class="overflow-hidden"><h2 class="h6 text-truncate mb-0">{{ $post->title }}</h2><small class="text-muted">{{ $post->author }} · {{ str($post->author_role)->title() }}@if($post->unit_no) · Unit # {{ $post->unit_no }}@endif</small></div></div><div class="d-flex gap-1 flex-shrink-0">@if($post->photo_id)<button type="button" class="btn btn-sm btn-outline-secondary lost-found-photo" data-bs-toggle="modal" data-bs-target="#lostFoundPhotoModal" data-image-url="{{ route('evidence.show', $post->photo_id) }}" data-image-title="{{ $post->title }}"><x-button-icon name="photo" /><span class="visually-hidden">View photo</span></button>@endif @if($post->status === 'active' && (auth()->user()->hasRole('admin') || auth()->id() === $post->created_by))<form method="post" action="{{ route('lost-and-found.resolve', $post->id) }}">@csrf @method('PATCH')<button class="btn btn-sm btn-outline-success" title="Mark resolved"><x-button-icon name="check" /></button></form>@endif</div></header>
                <div class="lost-found-chat-messages">
                    <div class="lost-found-message sent"><div class="lost-found-message-meta"><span class="badge {{ $typeClass }}">{{ str($post->type)->title() }}</span><span class="badge {{ $statusClass }}">{{ str($post->status)->title() }}</span></div><p class="mb-2 fw-semibold">{{ $post->title }}</p><p class="mb-2" style="white-space: pre-line">{{ $post->description }}</p>@if($post->photo_id)<button type="button" class="lost-found-photo lost-found-photo-preview" data-bs-toggle="modal" data-bs-target="#lostFoundPhotoModal" data-image-url="{{ route('evidence.show', $post->photo_id) }}" data-image-title="{{ $post->title }}"><img src="{{ route('evidence.show', $post->photo_id) }}" alt="Photo attached to {{ $post->title }}" loading="lazy"></button>@endif<small>Posted {{ \Illuminate\Support\Carbon::parse($post->created_at)->format('M j, Y g:i A') }}@if($post->area) · {{ $post->area }}@endif</small></div>
                    @forelse($post->comments as $comment)
                        <div class="lost-found-message @if(auth()->id() === $comment->user_id) own @endif"><strong class="small">{{ auth()->id() === $comment->user_id ? 'You' : $comment->author }}</strong><div style="white-space: pre-line">{{ $comment->message }}</div><small>{{ \Illuminate\Support\Carbon::parse($comment->created_at)->format('M j, g:i A') }}</small></div>
                    @empty
                        <div class="lost-found-empty-replies">No replies yet. Start the conversation to coordinate a safe return.</div>
                    @endforelse
                    @if(auth()->user()->hasRole('admin'))<form method="post" action="{{ route('lost-and-found.moderate', $post->id) }}" class="text-center mt-3">@csrf @method('PATCH')<input type="hidden" name="status" value="{{ $post->status === 'hidden' ? 'active' : 'hidden' }}"><button class="btn btn-sm btn-outline-{{ $post->status === 'hidden' ? 'success' : 'danger' }}">{{ $post->status === 'hidden' ? 'Restore post' : 'Hide post' }}</button></form>@endif
                </div>
                @if($post->status === 'active')<form method="post" action="{{ route('lost-and-found.comments.store', $post->id) }}" class="lost-found-composer">@csrf<label class="visually-hidden" for="lostFoundComment{{ $post->id }}">Reply</label><input class="form-control" id="lostFoundComment{{ $post->id }}" name="message" maxlength="1500" placeholder="Write a reply…" required><button class="btn btn-success" aria-label="Send reply"><x-button-icon name="send" /></button></form>@else<div class="lost-found-thread-closed">This conversation is {{ $post->status }}.</div>@endif
            </article>
        @empty
            <div class="lost-found-no-thread"><div><x-module-icon module="lost_and_found" /><p class="mt-3 mb-0">Create a Lost or Found post to begin a community conversation.</p></div></div>
        @endforelse
    </section>
</div>

@if($posts->hasPages())<div class="mt-3">{{ $posts->onEachSide(1)->links() }}</div>@endif

<div class="modal fade" id="createLostFoundPostModal" tabindex="-1" aria-labelledby="createLostFoundPostModalTitle" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content"><form method="post" action="{{ route('lost-and-found.store') }}" enctype="multipart/form-data">@csrf<div class="modal-header"><h2 class="modal-title fs-5" id="createLostFoundPostModalTitle">Create Lost &amp; Found post</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><div class="row g-3"><div class="col-md-4"><label class="form-label" for="lostFoundType">Post type</label><select class="form-select" id="lostFoundType" name="type" required><option value="lost" @selected(old('type') === 'lost')>Lost item</option><option value="found" @selected(old('type') === 'found')>Found item</option></select></div><div class="col-md-8"><label class="form-label" for="lostFoundTitle">Item title</label><input class="form-control" id="lostFoundTitle" name="title" maxlength="150" value="{{ old('title') }}" required></div><div class="col-md-6"><label class="form-label" for="lostFoundUnit">Unit #</label><input class="form-control" id="lostFoundUnit" name="unit_no" maxlength="30" value="{{ old('unit_no') }}" placeholder="Optional"></div><div class="col-md-6"><label class="form-label" for="lostFoundArea">Area found/lost</label><input class="form-control" id="lostFoundArea" name="area" maxlength="120" value="{{ old('area') }}" placeholder="Lobby, parking area, etc."></div><div class="col-12"><label class="form-label" for="lostFoundDescription">Description</label><textarea class="form-control" id="lostFoundDescription" name="description" rows="5" maxlength="3000" required>{{ old('description') }}</textarea></div><div class="col-12"><label class="form-label" for="lostFoundPhoto">Photo</label><input class="form-control" id="lostFoundPhoto" type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-photo-evidence><div class="form-text">Optional · JPG, PNG, or WebP · maximum 5 MB.</div></div></div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success"><x-button-icon name="send" />Publish</button></div></form></div></div></div>
<div class="modal fade" id="lostFoundPhotoModal" tabindex="-1" aria-labelledby="lostFoundPhotoModalTitle" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h2 class="modal-title fs-5" id="lostFoundPhotoModalTitle">Lost &amp; Found photo</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body text-center"><img id="lostFoundPhotoModalImage" class="img-fluid rounded" alt=""></div></div></div></div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const selectThread = id => { document.querySelectorAll('[data-chat-thread]').forEach(button => button.classList.toggle('active', button.dataset.chatThread === id)); document.querySelectorAll('[data-chat-pane]').forEach(pane => pane.classList.toggle('d-none', pane.dataset.chatPane !== id)); };
    document.querySelectorAll('[data-chat-thread]').forEach(button => button.addEventListener('click', () => selectThread(button.dataset.chatThread)));
    document.querySelectorAll('.lost-found-photo').forEach(button => button.addEventListener('click', () => { const image = document.getElementById('lostFoundPhotoModalImage'); image.src = button.dataset.imageUrl; image.alt = button.dataset.imageTitle; document.getElementById('lostFoundPhotoModalTitle').textContent = button.dataset.imageTitle; }));
    document.getElementById('lostFoundPhotoModal').addEventListener('hidden.bs.modal', () => document.getElementById('lostFoundPhotoModalImage').removeAttribute('src'));
    @if($errors->any()) new bootstrap.Modal(document.getElementById('createLostFoundPostModal')).show(); @endif
});
</script>
@endsection
