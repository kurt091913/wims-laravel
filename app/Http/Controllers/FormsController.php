<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class FormsController extends Controller
{
    public function index(Request $request)
    {
        if ($request->user()->hasRole('homeowner')) {
            return app(HomeownerFormRequestController::class)->index($request);
        }

        return view('forms.index');
    }

    public function downloadTemplate(string $form)
    {
        $templates = [
            'visitor-access' => ['visitor-pre-authorization-access-log.pdf', 'Visitor Pre-Authorization and Access Log.pdf'],
            'repair-work-permit' => ['renovation-fit-out-repair-work-permit.pdf', 'Renovation - Fit-Out - Repair Work Permit.pdf'],
            'maintenance-work-order' => ['maintenance-request-work-order.pdf', 'Maintenance Request & Work Order.pdf'],
            'incident-security-report' => ['incident-accident-security-report.pdf', 'Incident - Accident - Security Report.pdf'],
            'complaint-feedback' => ['complaint-concern-feedback-form.pdf', 'Complaint - Concern - Feedback Form.pdf'],
            'amenity-reservation' => ['amenity-function-room-reservation.pdf', 'Amenity - Function Room Reservation.pdf'],
            'parking-vehicle' => ['parking-vehicle-registration.pdf', 'Parking & Vehicle Registration.pdf'],
            'access-card-key' => ['access-card-key-issuance-deactivation.pdf', 'Access Card - Key Issuance & Deactivation.pdf'],
            'parcel-delivery-log' => ['parcel-delivery-acceptance-release-log.pdf', 'Parcel - Delivery Acceptance & Release Log.pdf'],
            'pet-registration' => ['pet-registration-owner-undertaking.pdf', 'Pet Registration & Owner Undertaking.pdf'],
            'waste-moving-permit' => ['waste-bulky-item-moving-permit.pdf', 'Waste - Bulky Item - Moving Permit.pdf'],
            'violation-notice' => ['notice-violation-corrective-action.pdf', 'Notice of Violation & Corrective Action.pdf'],
            'utility-meter-log' => ['utility-meter-reading-log.pdf', 'Utility Meter Reading Log.pdf'],
            'lost-found-claim' => ['lost-found-report-claim.pdf', 'Lost & Found Report - Claim.pdf'],
            'document-request' => ['request-documents-certificate-account-inquiry.pdf', 'Request for Documents - Certificate - Account Inquiry.pdf'],
        ];
        abort_unless(isset($templates[$form]), 404);

        [$storedName, $downloadName] = $templates[$form];
        $path = storage_path('app/forms/templates/'.$storedName);
        abort_unless(is_file($path), 404);

        return response()->download($path, $downloadName, ['Content-Type' => 'application/pdf']);
    }
}
