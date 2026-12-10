<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ComplaintFeedbackController extends RequestFormController
{
    public function index(Request $request)
    {
        $records = $this->formRecords($request, 'complaint_concern_feedbacks')->select('id','case_reference_no','complainant_name','unit_location','date_submitted','resolution_status','created_at')->latest('id')->paginate(10);
        $formRecord = $request->filled('record') ? $this->formRecords($request, 'complaint_concern_feedbacks')->find($request->integer('record')) : null;
        abort_if($request->filled('record') && ! $formRecord, 404);
        $formValues = $formRecord ? $this->formValues($formRecord) : [];
        return view('forms.complaint-feedback.index', compact('records','formRecord','formValues'));
    }

    public function store(Request $request) { return $this->save($request); }
    public function update(Request $request, int $record) { abort_unless($this->formRecords($request, 'complaint_concern_feedbacks')->where('id',$record)->exists(),404); return $this->save($request,$record); }

    private function save(Request $request, ?int $record = null)
    {
        $data=$request->validate([
            'complainant_name'=>'nullable|string|max:150','unit_location'=>'nullable|string|max:150','preferred_contact'=>'nullable|string|max:150','date_submitted'=>'required|date','contact_methods'=>'nullable|array','contact_methods.*'=>['string',Rule::in(['call','email','written','other'])],'contact_method_other'=>'nullable|string|max:100','confidentiality_requested'=>'nullable|boolean',
            'categories'=>'required|array|min:1','categories.*'=>['string',Rule::in(['noise','cleanliness','security','staff_service','damage','other'])],'category_other'=>'nullable|string|max:100','concern_date_time_location'=>'nullable|string|max:255','person_area_concerned'=>'nullable|string|max:255','concern_description'=>'required|string|max:5000',
            'case_reference_no'=>'nullable|string|max:100','received_by'=>'nullable|string|max:150','received_at'=>'nullable|date','assigned_to'=>'nullable|string|max:150','target_response_date'=>'nullable|date','actions_taken'=>'nullable|string|max:4000','resolution_status'=>['nullable',Rule::in(['open','in_progress','resolved','referred'])],'complainant_updated_at'=>'nullable|date','closed_at'=>'nullable|date',
            'case_handler_name'=>'nullable|string|max:150','case_handler_signature'=>'nullable|string|max:150','case_handler_signed_at'=>'nullable|date','reviewer_name'=>'nullable|string|max:150','reviewer_signature'=>'nullable|string|max:150','reviewer_signed_at'=>'nullable|date',
        ]);
        foreach(['contact_methods','categories'] as $field)$data[$field]=json_encode($data[$field]??[]);
        $data['updated_at']=now();
        if($record)$this->formRecords($request, 'complaint_concern_feedbacks')->where('id',$record)->update($data);
        else DB::table('complaint_concern_feedbacks')->insert($data+['created_by'=>$request->user()->id,'created_at'=>now()]);
        return redirect()->route('forms.complaint-feedback.index',$record?['record'=>$record]:[])->with('success',$record?'Complaint / feedback record updated.':'Complaint / feedback record saved.');
    }

    private function formValues(object $record): array
    {
        $values=(array)$record; foreach(['contact_methods','categories'] as $field)$values[$field.'[]']=json_decode($record->{$field}??'[]',true)?:[]; return $values;
    }
}
