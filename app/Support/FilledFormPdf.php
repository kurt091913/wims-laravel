<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class FilledFormPdf
{
    private const PAGE_WIDTH = 612;
    private const PAGE_HEIGHT = 792;

    public static function visitor(object $record): StreamedResponse
    {
        $accessLog = json_decode($record->access_log ?? '[]', true) ?: [];
        $text = [
            [163, 177, self::dateTime($record->expected_arrival_at)], [403, 177, self::dateTime($record->expected_departure_at)],
            [163, 202, $record->visitor_full_name], [403, 202, $record->visitor_count],
            [163, 227, $record->unit_to_visit], [403, 227, $record->resident_host],
            [163, 252, $record->host_contact], [403, 252, $record->purpose_of_visit],
            [163, 277, $record->vehicle_plate_no], [403, 277, $record->pre_authorized_by],
            [163, 479, $record->exception_reason, 7, 2], [163, 510, self::dateTime($record->supervisor_notified_at)], [403, 510, $record->action_taken],
            [67, 618, $record->security_supervisor_name], [67, 628, $record->security_supervisor_signature], [67, 638, self::dateTime($record->security_supervisor_signed_at)],
            [310, 618, $record->pmo_reviewer_name], [310, 628, $record->pmo_reviewer_signature], [310, 638, self::dateTime($record->pmo_reviewed_at)],
        ];
        foreach (array_slice($accessLog, 0, 4) as $index => $row) {
            $y = 348 + ($index * 17);
            $text[] = [66, $y, trim(($row['id_checked'] ?? false) ? 'X  '.($row['visitor_name'] ?? '') : ($row['visitor_name'] ?? '')), 7];
            $text[] = [164, $y, $row['time_in'] ?? '', 7]; $text[] = [242, $y, $row['time_out'] ?? '', 7];
            $text[] = [330, $y, $row['pass_no'] ?? '', 7]; $text[] = [426, $y, $row['guard_remarks'] ?? '', 7];
        }

        return self::download('visitor-pre-authorization-access-log-1.jpg', 'visitor-access-log-'.$record->id.'.pdf', $text);
    }

    public static function repairPermit(object $record): StreamedResponse
    {
        $nature = array_flip(json_decode($record->nature_of_work ?? '[]', true) ?: []);
        $documents = array_flip(json_decode($record->documents_submitted ?? '[]', true) ?: []);
        $conditions = array_flip(json_decode($record->site_conditions ?? '[]', true) ?: []);
        $text = [
            [163, 177, $record->unit_tower], [403, 177, $record->applicant_name], [163, 202, $record->contractor_company], [403, 202, $record->mobile_email],
            [163, 211, self::date($record->proposed_start_on).' - '.self::date($record->proposed_end_on)], [403, 211, $record->working_hours_requested],
            [163, 260, $record->detailed_scope, 7, 2],
            [163, 508, self::date($record->permit_valid_from).' - '.self::date($record->permit_valid_to)], [403, 508, $record->permit_no],
            [163, 522, trim(($record->deposit_fee !== null ? number_format((float) $record->deposit_fee, 2) : '').' '.$record->receipt_ref)], [403, 522, self::date($record->inspection_date)], [67, 580, $record->conditions_restrictions, 7, 2],
        ];
        foreach (['civil'=>165, 'electrical'=>203, 'plumbing'=>255, 'ac'=>307, 'painting'=>331, 'other'=>385] as $field => $x) {
            if (isset($nature[$field])) $text[] = [$x, 235, 'X', 7];
        }
        if ($record->nature_of_work_other) $text[] = [402, 235, $record->nature_of_work_other, 7];
        foreach (['scope_method','contractor_ids','permits','safety','insurance'] as $index => $field) $text[] = [67, 321 + ($index * 16), isset($documents[$field]) ? 'X' : '', 7];
        foreach (['plans','business_docs','materials','debris','schedule'] as $index => $field) $text[] = [310, 321 + ($index * 16), isset($documents[$field]) ? 'X' : '', 7];
        foreach (['no_structural','utilities','safe_exits','inspection'] as $index => $field) $text[] = [67, 423 + ($index * 16), isset($conditions[$field]) ? 'X' : '', 7];
        foreach (['no_common_systems','protection','designated_route'] as $index => $field) $text[] = [310, 423 + ($index * 16), isset($conditions[$field]) ? 'X' : '', 7];
        foreach ([['applicant', 67], ['engineer', 228], ['approver', 390]] as [$role, $x]) {
            $text[] = [$x, 610, $record->{$role.'_signatory_name'} ?? '', 7]; $text[] = [$x, 620, $record->{$role.'_signature'} ?? '', 7]; $text[] = [$x, 630, self::date($record->{$role.'_signed_at'} ?? null), 7];
        }

        return self::download('renovation-fit-out-repair-work-permit-1.jpg', 'repair-work-permit-'.$record->id.'.pdf', $text);
    }

    public static function maintenanceWorkOrder(object $record): StreamedResponse
    {
        $categories = implode(', ', json_decode($record->categories ?? '[]', true) ?: []);
        if ($record->category_other) $categories .= ($categories ? '; ' : '').$record->category_other;
        $text = [
            [163, 184, trim(($record->request_no ?: '').' '.self::date($record->request_date))], [403, 184, ucfirst($record->priority)],
            [163, 209, $record->requester_unit], [403, 209, $record->contact_no], [163, 234, $record->location_asset], [403, 234, $categories, 7],
            [163, 259, self::dateTime($record->issue_first_observed_at)], [403, 259, $record->access_availability], [67, 295, $record->problem_description, 7, 3],
            [163, 395, $record->assigned_to_vendor], [403, 395, self::dateTime($record->target_at)], [163, 420, $record->work_order_no], [403, 420, $record->charge_classification ? str($record->charge_classification)->replace('_', ' ')->title() : ''],
            [163, 445, $record->access_approval], [403, 445, $record->parts_purchase_approval], [67, 513, $record->technician_completion, 7, 3],
            [163, 584, self::dateTime($record->started_at).' - '.self::dateTime($record->finished_at)], [403, 584, $record->status ? ucfirst($record->status) : ''], [163, 609, $record->follow_up_required === null ? '' : ((bool) $record->follow_up_required ? 'X Yes' : 'X No')], [403, 609, self::date($record->follow_up_date)],
        ];
        foreach ([['technician', 67], ['requester', 228], ['pmo_verifier', 390]] as [$role, $x]) {
            $text[] = [$x, 667, $record->{$role.'_name'} ?? '', 7]; $text[] = [$x, 677, $record->{$role.'_signature'} ?? '', 7]; $text[] = [$x, 687, self::date($record->{$role.'_signed_at'} ?? null), 7];
        }

        return self::download('maintenance-request-work-order-1.jpg', 'maintenance-work-order-'.$record->id.'.pdf', $text);
    }

    public static function approvedHomeownerRequest(object $record, string $formType): StreamedResponse
    {
        $lines = [
            'VALLEY VIEW TOWNSHIP',
            'APPROVED HOMEOWNER REQUEST',
            '',
            'Reference No.: '.$record->reference_no,
            'Requested Form: '.$formType,
            'Status: APPROVED',
            'Homeowner: '.$record->requester_name.($record->requester_unit ? ' · Unit '.$record->requester_unit : ''),
            'Submitted: '.self::dateTime($record->created_at),
            'Approved: '.self::dateTime($record->reviewed_at),
            'Approved By: '.($record->reviewer_name ?: 'Property Management Office'),
            'Requested Date: '.($record->requested_for ? self::date($record->requested_for) : 'Not specified'),
            '',
            'REQUEST SUBJECT',
            $record->subject,
            '',
            'REQUEST DETAILS',
            $record->details,
            '',
            'APPROVAL CONDITIONS / REMARKS',
            $record->admin_comment ?: 'Approved as submitted.',
            '',
            'This system-generated document confirms the approved request above. Keep it available when using the requested service, amenity, permit, or access authorization.',
        ];

        return response()->streamDownload(static function () use ($lines): void {
            echo self::textDocument($lines);
        }, 'approved-request-'.str($record->reference_no)->lower()->replace(' ', '-').'.pdf', ['Content-Type' => 'application/pdf']);
    }

    /** @param list<array{0:float|int,1:float|int,2:mixed,3?:float|int,4?:int}> $text */
    private static function download(string $background, string $fileName, array $text): StreamedResponse
    {
        $path = storage_path('app/forms/template-images/'.$background);
        abort_unless(is_file($path), 404);
        $pdf = self::build($path, $text);

        return response()->streamDownload(static function () use ($pdf): void { echo $pdf; }, $fileName, ['Content-Type' => 'application/pdf']);
    }

    /** @param list<array{0:float|int,1:float|int,2:mixed,3?:float|int,4?:int}> $text */
    private static function build(string $backgroundPath, array $text): string
    {
        $jpeg = file_get_contents($backgroundPath);
        $image = getimagesize($backgroundPath);
        if ($jpeg === false || $image === false) abort(500, 'Form template cannot be rendered.');
        $stream = "q\n612 0 0 792 0 0 cm\n/Im0 Do\nQ\n";
        foreach ($text as $item) {
            [$x, $top, $value] = $item;
            $fontSize = $item[3] ?? 8;
            $maxLines = $item[4] ?? 1;
            if ($value === null || $value === '') continue;
            foreach (self::lines((string) $value, $maxLines, (float) $fontSize) as $lineIndex => $line) {
                $y = self::PAGE_HEIGHT - (float) $top - ($lineIndex * ((float) $fontSize + 1.5));
                $stream .= sprintf("BT /F1 %.2F Tf 0 0 0 rg 1 0 0 1 %.2F %.2F Tm (%s) Tj ET\n", $fontSize, $x, $y, self::escape($line));
            }
        }
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /XObject << /Im0 4 0 R >> /Font << /F1 5 0 R >> >> /Contents 6 0 R >>',
            4 => "<< /Type /XObject /Subtype /Image /Width {$image[0]} /Height {$image[1]} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ".strlen($jpeg)." >>\nstream\n{$jpeg}\nendstream",
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            6 => '<< /Length '.strlen($stream)." >>\nstream\n{$stream}endstream",
        ];
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $offsets = [0];
        foreach ($objects as $id => $object) { $offsets[$id] = strlen($pdf); $pdf .= "{$id} 0 obj\n{$object}\nendobj\n"; }
        $xref = strlen($pdf); $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($objects as $id => $_) $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        return $pdf."trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    }

    /** @param list<string> $sections */
    private static function textDocument(array $sections): string
    {
        $lines = [];
        foreach ($sections as $section) {
            if ($section === '') {
                $lines[] = '';
                continue;
            }

            foreach (preg_split('/\R/', wordwrap((string) $section, 92, "\n", true)) ?: [] as $line) {
                $lines[] = $line;
            }
        }

        $pages = array_chunk($lines, 46);
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pageIds = [];
        foreach ($pages as $index => $pageLines) {
            $pageId = 4 + ($index * 2);
            $contentId = $pageId + 1;
            $pageIds[] = $pageId;
            $stream = "BT /F1 10 Tf 50 750 Td\n";
            foreach ($pageLines as $line) {
                $stream .= '('.self::escape($line).") Tj 0 -15 Td\n";
            }
            $stream .= "ET\n";
            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R >> >> /Contents {$contentId} 0 R >>";
            $objects[$contentId] = '<< /Length '.strlen($stream)." >>\nstream\n{$stream}endstream";
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', array_map(static fn (int $id): string => $id.' 0 R', $pageIds)).'] /Count '.count($pageIds).' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$object}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach (array_keys($objects) as $id) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }

        return $pdf.'trailer' . "\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    }

    private static function escape(string $value): string
    {
        $value = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $value) ?: '';
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $value);
    }

    /** @return list<string> */
    private static function lines(string $value, int $maxLines, float $fontSize): array
    {
        $limit = max(18, (int) (88 / max(1, $fontSize / 7)));
        return array_slice(preg_split('/\R/', wordwrap($value, $limit, "\n", true)) ?: [], 0, $maxLines);
    }

    private static function date(mixed $value): string { return $value ? Carbon::parse($value)->format('m/d/Y') : ''; }
    private static function dateTime(mixed $value): string { return $value ? Carbon::parse($value)->format('m/d/Y g:i A') : ''; }
}
