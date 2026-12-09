<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $pet->name }} · Pet Registration</title>@vite(['resources/css/app.css'])</head>
<body class="bg-light">
<main class="container py-5" style="max-width:560px">
    <section class="card shadow-sm">
        <div class="card-body p-4 text-center">
            <p class="text-success fw-semibold mb-2">REGISTERED PET</p>
            @if ($profilePhoto)
                <img class="rounded-circle object-fit-cover border mb-3" src="{{ route('pets.public-photo', request()->route('token')) }}" width="160" height="160" alt="{{ $pet->name }} profile picture">
            @endif
            <h1 class="h2">{{ $pet->name }}</h1>
            <p class="text-muted mb-4">
                {{ $pet->type }}
                @if ($pet->breed)
                    · {{ $pet->breed }}
                @endif
            </p>
            <dl class="row text-start mb-0">
                <dt class="col-5">Sex</dt>
                <dd class="col-7">{{ str($pet->sex)->title() }}</dd>
                <dt class="col-5">Vaccination</dt>
                <dd class="col-7">{{ $vaccinationLabel }}</dd>
                <dt class="col-5">Owner</dt>
                <dd class="col-7">{{ $pet->homeowner_name }}</dd>
                <dt class="col-5">Building</dt>
                <dd class="col-7">{{ $pet->building_name ?: 'Not recorded' }}</dd>
                <dt class="col-5">Condo unit</dt>
                <dd class="col-7">{{ $pet->room_no ?: $pet->unit_no ?: 'Not recorded' }}</dd>
                @if ($pet->color_marks)
                    <dt class="col-5">Identification</dt>
                    <dd class="col-7">{{ $pet->color_marks }}</dd>
                @endif
                @if ($pet->show_owner_contact && $pet->phone)
                    <dt class="col-5">Contact</dt>
                    <dd class="col-7"><a href="tel:{{ $pet->phone }}">{{ $pet->phone }}</a></dd>
                @endif
            </dl>
        </div>
    </section>
</main>
</body>
</html>
