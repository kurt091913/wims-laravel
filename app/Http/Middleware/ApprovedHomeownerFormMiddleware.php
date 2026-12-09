<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class ApprovedHomeownerFormMiddleware
{
    private const FORM_TYPES = [
        'forms.visitor-access.' => 'visitor-access',
        'forms.repair-work-permit.' => 'repair-work-permit',
        'forms.maintenance-work-order.' => 'maintenance-work-order',
        'forms.incident-security-report.' => 'incident-security-report',
        'forms.complaint-feedback.' => 'complaint-feedback',
        'forms.amenity-reservation.' => 'amenity-reservation',
        'forms.parking-vehicle.' => 'parking-vehicle',
        'forms.access-card-key.' => 'access-card-key',
        'forms.parcel-delivery-log.' => 'parcel-delivery-log',
        'forms.pet-registration.' => 'pet-registration',
        'forms.waste-moving-permit.' => 'waste-moving-permit',
        'forms.violation-notice.' => 'violation-notice',
        'forms.utility-meter-log.' => 'utility-meter-log',
        'forms.lost-found-claim.' => 'lost-found-claim',
        'forms.document-request.' => 'document-request',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->hasRole('admin')) return $next($request);
        abort_unless($request->user()?->hasRole('homeowner'), 403);

        $routeName = (string) $request->route()?->getName();
        $formType = collect(self::FORM_TYPES)->first(fn ($type, $prefix) => str_starts_with($routeName, $prefix));
        abort_unless($formType, 403);
        $requestId = $request->session()->get('approved_form_access.'.$formType);
        abort_unless($requestId, 403);

        $isApproved = DB::table('homeowner_form_requests')->where('id', $requestId)
            ->where('requester_id', $request->user()->id)->where('form_type', $formType)->where('status', 'approved')->exists();
        abort_unless($isApproved, 403);

        return $next($request);
    }
}
