<?php

namespace App\Http\Controllers;

use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class HomeownerAccountController extends Controller
{
    public const PET_VACCINATIONS = [
        'not_yet_vaccinated' => 'Not yet vaccinated',
        'partially_vaccinated' => 'Partially vaccinated',
        'fully_vaccinated' => 'Fully vaccinated (up to date)',
    ];

    public static function vaccinationLabel(?string $status): string
    {
        if (isset(self::PET_VACCINATIONS[$status])) return self::PET_VACCINATIONS[$status];
        if (in_array($status, ['dog_not_vaccinated', 'cat_not_vaccinated', 'other_not_vaccinated'], true)) return self::PET_VACCINATIONS['not_yet_vaccinated'];
        if (in_array($status, ['dog_up_to_date', 'cat_up_to_date'], true)) return self::PET_VACCINATIONS['fully_vaccinated'];

        return $status ? self::PET_VACCINATIONS['partially_vaccinated'] : 'Not recorded';
    }

    public function index(Request $request)
    {
        $isAdmin = $request->user()->hasRole('admin');
        $homeownerLocation = $isAdmin ? null : DB::table('users as u')
            ->leftJoin('building_rooms as r', 'r.id', '=', 'u.room_id')
            ->leftJoin('building_floors as f', 'f.id', '=', 'r.floor_id')
            ->leftJoin('residential_buildings as b', 'b.id', '=', 'f.building_id')
            ->where('u.id', $request->user()->id)
            ->select('u.unit_no', 'r.room_no', 'f.floor_number', 'b.name as building_name')
            ->first();
        $residents = DB::table('homeowner_residents as r')->join('users as u', 'u.id', '=', 'r.homeowner_id')
            ->select('r.*', 'u.name as homeowner_name', 'u.unit_no')
            ->when(! $isAdmin, fn ($query) => $query->where('r.homeowner_id', $request->user()->id))
            ->orderByDesc('r.status')->orderBy('r.full_name')->get();
        $pets = DB::table('homeowner_pets as p')->join('users as u', 'u.id', '=', 'p.homeowner_id')
            ->select('p.*', 'u.name as homeowner_name', 'u.unit_no')
            ->addSelect(['profile_photo_id' => DB::table('tbl_evidence as e')->select('e.id')
                ->where('e.record_type', 'homeowner_pet_profile')->whereColumn('e.record_id', 'p.id')->latest('e.id')->limit(1)])
            ->when(! $isAdmin, fn ($query) => $query->where('p.homeowner_id', $request->user()->id))
            ->orderByDesc('p.status')->orderBy('p.name')->get();

        return view('homeowner.account', compact('residents', 'pets', 'isAdmin', 'homeownerLocation'));
    }

    public function storeResident(Request $request)
    {
        $data = $request->validate([
            'full_name' => 'required|string|max:255', 'relationship' => 'required|string|max:50',
            'phone' => 'nullable|string|max:30', 'email' => 'nullable|email|max:255',
            'emergency_contact' => 'nullable|string|max:120',
        ]);
        DB::table('homeowner_residents')->insert($data + [
            'homeowner_id' => $request->user()->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return back()->with('success', 'Resident added to your unit.');
    }

    public function storePet(Request $request)
    {
        $vaccinationValues = array_keys(self::PET_VACCINATIONS);
        $data = $request->validate([
            'name' => 'required|string|max:100', 'type' => ['required', Rule::in(['Dog', 'Cat', 'Bird', 'Other'])], 'breed' => 'nullable|string|max:100',
            'color_marks' => 'nullable|string|max:150', 'sex' => ['required', Rule::in(['male', 'female', 'unknown'])],
            'date_of_birth' => 'nullable|date|before_or_equal:today', 'vaccination_status' => ['required', Rule::in($vaccinationValues)],
            'profile_photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'show_owner_contact' => 'nullable|boolean',
        ], ['profile_photo.max' => 'Profile picture must not exceed 5 MB.']);
        $photo = $request->file('profile_photo');
        unset($data['profile_photo']);
        $data['show_owner_contact'] = $request->boolean('show_owner_contact');
        DB::transaction(function () use ($data, $photo, $request): void {
            $petId = DB::table('homeowner_pets')->insertGetId($data + [
                'homeowner_id' => $request->user()->id, 'status' => 'active', 'qr_token' => (string) Str::uuid(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($photo) $this->storePetPhoto($photo, $petId, $request->user()->id);
        });

        return back()->with('success', 'Pet registered and QR code created.');
    }

    public function togglePetStatus(Request $request, int $pet)
    {
        $record = DB::table('homeowner_pets')->where('id', $pet)
            ->when(! $request->user()->hasRole('admin'), fn ($query) => $query->where('homeowner_id', $request->user()->id))
            ->first(['id', 'status']);
        abort_unless($record, 404);

        $status = $record->status === 'active' ? 'inactive' : 'active';
        DB::table('homeowner_pets')->where('id', $record->id)->update(['status' => $status, 'updated_at' => now()]);

        return back()->with('success', 'Pet marked as '.$status.'.');
    }

    public function petQrCode(Request $request, int $pet)
    {
        $record = DB::table('homeowner_pets as p')->join('users as u', 'u.id', '=', 'p.homeowner_id')
            ->where('p.id', $pet)->where('p.homeowner_id', $request->user()->id)
            ->select('p.*', 'u.name as homeowner_name', 'u.unit_no', 'u.phone')->first();
        abort_unless($record, 404);
        $publicCardUrl = rtrim((string) config('app.url'), '/').route('pets.public-card', $record->qr_token, false);
        $result = (new SvgWriter())->write(new QrCode(data: $publicCardUrl, errorCorrectionLevel: ErrorCorrectionLevel::High, size: 360, margin: 12));
        $response = response($result->getString(), 200, ['Content-Type' => $result->getMimeType()]);

        return $request->boolean('download')
            ? $response->header('Content-Disposition', 'attachment; filename="pet-'.$record->id.'-qr.svg"')
            : $response;
    }

    public function publicPetCard(string $token)
    {
        $pet = DB::table('homeowner_pets as p')->join('users as u', 'u.id', '=', 'p.homeowner_id')
            ->leftJoin('building_rooms as r', 'r.id', '=', 'u.room_id')
            ->leftJoin('building_floors as f', 'f.id', '=', 'r.floor_id')
            ->leftJoin('residential_buildings as b', 'b.id', '=', 'f.building_id')
            ->where('p.qr_token', $token)->where('p.status', 'active')
            ->select('p.id', 'p.name', 'p.type', 'p.breed', 'p.sex', 'p.color_marks', 'p.vaccination_status', 'p.show_owner_contact', 'u.name as homeowner_name', 'u.unit_no', 'u.phone', 'r.room_no', 'f.floor_number', 'b.name as building_name')
            ->first();
        abort_unless($pet, 404);

        $profilePhoto = DB::table('tbl_evidence')->where('record_type', 'homeowner_pet_profile')->where('record_id', $pet->id)->exists();
        $vaccinationLabel = self::vaccinationLabel($pet->vaccination_status);

        return view('homeowner.pet-card', compact('pet', 'profilePhoto', 'vaccinationLabel'));
    }

    public function publicPetPhoto(string $token)
    {
        $pet = DB::table('homeowner_pets')->where('qr_token', $token)->where('status', 'active')->first(['id']);
        abort_unless($pet, 404);
        $photo = DB::table('tbl_evidence')->where('record_type', 'homeowner_pet_profile')->where('record_id', $pet->id)->latest('id')->first();
        abort_unless($photo, 404);

        return response($photo->file_data, 200, ['Content-Type' => $photo->mime_type, 'Cache-Control' => 'public, max-age=86400']);
    }

    private function storePetPhoto($photo, int $petId, int $userId): void
    {
        $name = preg_replace('/[\x00-\x1F\x7F]/', '', basename($photo->getClientOriginalName())) ?: 'pet-profile-photo';
        DB::table('tbl_evidence')->insert([
            'record_type' => 'homeowner_pet_profile', 'record_id' => $petId, 'uploaded_by' => $userId,
            'original_name' => $name, 'mime_type' => $photo->getMimeType(), 'file_size' => $photo->getSize(), 'file_data' => $photo->get(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
