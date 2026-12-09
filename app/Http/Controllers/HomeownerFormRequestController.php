<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class HomeownerFormRequestController extends Controller
{
    private const ADMIN_FORM_ROUTES = [
        'visitor-access' => 'forms.visitor-access.index',
        'repair-work-permit' => 'forms.repair-work-permit.index',
        'maintenance-work-order' => 'forms.maintenance-work-order.index',
        'incident-security-report' => 'forms.incident-security-report.index',
        'complaint-feedback' => 'forms.complaint-feedback.index',
        'amenity-reservation' => 'forms.amenity-reservation.index',
        'parking-vehicle' => 'forms.parking-vehicle.index',
        'access-card-key' => 'forms.access-card-key.index',
        'parcel-delivery-log' => 'forms.parcel-delivery-log.index',
        'pet-registration' => 'forms.pet-registration.index',
        'waste-moving-permit' => 'forms.waste-moving-permit.index',
        'violation-notice' => 'forms.violation-notice.index',
        'utility-meter-log' => 'forms.utility-meter-log.index',
        'lost-found-claim' => 'forms.lost-found-claim.index',
        'document-request' => 'forms.document-request.index',
    ];

    public const FORM_TYPES = [
        'visitor-access' => 'Visitor Pre-Authorization & Access',
        'repair-work-permit' => 'Renovation / Fit-Out / Repair Work Permit',
        'maintenance-work-order' => 'Maintenance Request & Work Order',
        'incident-security-report' => 'Incident / Accident / Security Report',
        'complaint-feedback' => 'Complaint / Concern / Feedback',
        'amenity-reservation' => 'Amenity / Function Room Reservation',
        'parking-vehicle' => 'Parking & Vehicle Registration',
        'access-card-key' => 'Access Card / Key Request',
        'parcel-delivery-log' => 'Parcel / Delivery Concern',
        'pet-registration' => 'Pet Registration',
        'waste-moving-permit' => 'Waste / Bulky Item / Moving Permit',
        'violation-notice' => 'Notice of Violation & Corrective Action',
        'utility-meter-log' => 'Utility Meter Reading Log',
        'lost-found-claim' => 'Lost & Found Report / Claim',
        'document-request' => 'Request for Documents / Certificate / Account Inquiry',
    ];

    public function index(Request $request)
    {
        $status = $request->string('status')->toString();
        $requests = DB::table('homeowner_form_requests')
            ->where('requester_id', $request->user()->id)
            ->when(in_array($status, $this->statuses(), true), fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('forms.homeowner-requests', [
            'requests' => $requests,
            'status' => $status,
            'formTypes' => self::FORM_TYPES,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'form_type' => ['required', Rule::in(array_keys(self::FORM_TYPES))],
            'subject' => 'required|string|max:180',
            'requested_for' => 'nullable|date|after_or_equal:today',
            'details' => 'required|string|max:5000',
            'attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        $now = now();
        $id = DB::table('homeowner_form_requests')->insertGetId([
            'reference_no' => 'RFR-'.now()->format('Y').'-'.str_pad((string) ((int) DB::table('homeowner_form_requests')->max('id') + 1), 5, '0', STR_PAD_LEFT),
            'requester_id' => $request->user()->id,
            'form_type' => $data['form_type'],
            'subject' => $data['subject'],
            'requested_for' => $data['requested_for'] ?? null,
            'details' => $data['details'],
            'attachment_path' => $request->hasFile('attachment') ? $request->file('attachment')->store('form-request-attachments') : null,
            'status' => 'submitted',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->recordHistory($id, $request->user()->id, null, 'submitted', 'Request submitted.');

        return redirect()->route('forms.index')->with('success', 'Your request was submitted. Reference: RFR-'.now()->format('Y').'-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT));
    }

    public function show(Request $request, int $formRequest)
    {
        $record = DB::table('homeowner_form_requests')
            ->leftJoin('users as requester', 'requester.id', '=', 'homeowner_form_requests.requester_id')
            ->leftJoin('users as reviewer', 'reviewer.id', '=', 'homeowner_form_requests.reviewed_by')
            ->where('homeowner_form_requests.id', $formRequest)
            ->select('homeowner_form_requests.*', 'requester.name as requester_name', 'requester.email as requester_email', 'requester.unit_no as requester_unit', 'reviewer.name as reviewer_name')
            ->first();
        abort_unless($record, 404);
        abort_unless($request->user()->hasRole('admin') || $record->requester_id === $request->user()->id, 403);

        $history = DB::table('homeowner_form_request_histories')
            ->leftJoin('users', 'users.id', '=', 'homeowner_form_request_histories.actor_id')
            ->where('form_request_id', $record->id)
            ->select('homeowner_form_request_histories.*', 'users.name as actor_name')
            ->oldest('id')
            ->get();

        return view('forms.request-show', compact('record', 'history'));
    }

    public function resubmit(Request $request, int $formRequest)
    {
        $record = DB::table('homeowner_form_requests')->find($formRequest);
        abort_unless($record && $record->requester_id === $request->user()->id && $record->status === 'needs_information', 403);
        $data = $request->validate(['response' => 'required|string|max:5000']);
        $note = "Homeowner response:\n".$data['response'];

        DB::table('homeowner_form_requests')->where('id', $formRequest)->update([
            'status' => 'submitted',
            'homeowner_response' => $data['response'],
            'updated_at' => now(),
        ]);
        $this->recordHistory($formRequest, $request->user()->id, 'needs_information', 'submitted', $note);

        return back()->with('success', 'Your additional information was sent to the admin.');
    }

    public function reviewIndex(Request $request)
    {
        $status = $request->string('status')->toString();
        $requests = DB::table('homeowner_form_requests')
            ->join('users', 'users.id', '=', 'homeowner_form_requests.requester_id')
            ->select('homeowner_form_requests.*', 'users.name as requester_name', 'users.unit_no as requester_unit')
            ->when(in_array($status, $this->statuses(), true), fn ($query) => $query->where('status', $status))
            ->orderByRaw("case when status in ('submitted', 'needs_information') then 0 when status = 'under_review' then 1 else 2 end")
            ->latest('homeowner_form_requests.id')
            ->paginate(15)
            ->withQueryString();

        $counts = DB::table('homeowner_form_requests')
            ->selectRaw("count(*) as total, sum(case when status = 'submitted' then 1 else 0 end) as submitted, sum(case when status = 'under_review' then 1 else 0 end) as under_review, sum(case when status = 'needs_information' then 1 else 0 end) as needs_information")
            ->first();

        return view('forms.review-requests', compact('requests', 'status', 'counts'));
    }

    public function review(Request $request, int $formRequest)
    {
        $record = DB::table('homeowner_form_requests')->find($formRequest);
        abort_unless($record, 404);
        abort_if(in_array($record->status, ['approved', 'rejected', 'cancelled'], true), 422, 'This request is already closed.');

        $data = $request->validate([
            'status' => ['required', Rule::in(['under_review', 'needs_information', 'approved', 'rejected'])],
            'admin_comment' => 'required|string|max:5000',
        ]);

        DB::table('homeowner_form_requests')->where('id', $formRequest)->update([
            'status' => $data['status'],
            'admin_comment' => $data['admin_comment'],
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'updated_at' => now(),
        ]);
        $this->recordHistory($formRequest, $request->user()->id, $record->status, $data['status'], $data['admin_comment']);

        return redirect()->route('forms.requests.show', $formRequest)->with('success', 'Request status updated.');
    }

    public function downloadAttachment(Request $request, int $formRequest)
    {
        $record = DB::table('homeowner_form_requests')->find($formRequest);
        abort_unless($record && $record->attachment_path, 404);
        abort_unless($request->user()->hasRole('admin') || $record->requester_id === $request->user()->id, 403);
        abort_unless(Storage::exists($record->attachment_path), 404);

        return Storage::download($record->attachment_path);
    }

    public function downloadRequestedForm(Request $request, int $formRequest)
    {
        return redirect()->route('forms.requests.fill', $formRequest);
    }

    public function fillRequestedForm(Request $request, int $formRequest)
    {
        $record = $this->approvedFormRequest($request, $formRequest);
        $route = self::ADMIN_FORM_ROUTES[$record->form_type] ?? null;
        abort_unless($route, 404);
        if ($request->user()->hasRole('homeowner')) {
            $request->session()->put('approved_form_access.'.$record->form_type, $record->id);
        }

        return redirect()->route($route)
            ->with('success', 'Complete, save, and print the approved '.$this->formLabel($record->form_type).'.');
    }

    public function saveFilledForm(Request $request, int $formRequest)
    {
        $record = $this->approvedFormRequest($request, $formRequest);
        $data = $request->validate([
            'applicant_name' => 'required|string|max:150',
            'unit_no' => 'nullable|string|max:50',
            'form_details' => 'required|string|max:10000',
            'acknowledged' => 'accepted',
        ]);

        DB::table('homeowner_filled_forms')->updateOrInsert(
            ['form_request_id' => $record->id],
            [
                'form_type' => $record->form_type,
                'form_data' => json_encode([
                    'applicant_name' => $data['applicant_name'],
                    'unit_no' => $data['unit_no'] ?? null,
                    'form_details' => $data['form_details'],
                    'acknowledged' => true,
                ]),
                'saved_by' => $request->user()->id,
                'completed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );

        return redirect()->route('forms.requests.fill', $record->id)->with('success', 'Completed form saved. You can now print it.');
    }

    private function approvedFormRequest(Request $request, int $formRequest): object
    {
        $record = DB::table('homeowner_form_requests')
            ->leftJoin('users as requester', 'requester.id', '=', 'homeowner_form_requests.requester_id')
            ->leftJoin('users as reviewer', 'reviewer.id', '=', 'homeowner_form_requests.reviewed_by')
            ->where('homeowner_form_requests.id', $formRequest)
            ->select('homeowner_form_requests.*', 'requester.name as requester_name', 'requester.unit_no as requester_unit', 'reviewer.name as reviewer_name')
            ->first();
        abort_unless($record && $record->status === 'approved', 404);
        abort_unless($request->user()->hasRole('admin') || $record->requester_id === $request->user()->id, 403);

        return $record;
    }

    private function formLabel(string $formType): string
    {
        return self::FORM_TYPES[$formType] ?? $formType;
    }

    private function recordHistory(int $formRequestId, ?int $actorId, ?string $fromStatus, string $toStatus, ?string $note = null): void
    {
        DB::table('homeowner_form_request_histories')->insert([
            'form_request_id' => $formRequestId,
            'actor_id' => $actorId,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'note' => $note,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function statuses(): array
    {
        return ['submitted', 'under_review', 'needs_information', 'approved', 'rejected', 'cancelled'];
    }
}
