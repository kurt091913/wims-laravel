<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\InventoryReportExporter;
use App\Services\StockService;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Support\ModuleAccess;
use Symfony\Component\HttpFoundation\Response;

class WimsController extends Controller
{
    public const FEE_CATEGORIES = [
        'monthly_due' => 'Monthly Due',
        'christmas_party_fund' => 'Christmas Party Funds',
        'repair_fund' => 'Repair Funds',
        'utility_fund' => 'Utility Funds',
    ];

    public static function feeCategoryLabel(?string $category): string
    {
        return self::FEE_CATEGORIES[$category] ?? ($category ?: self::FEE_CATEGORIES['monthly_due']);
    }

    public static function feePaymentStatusLabel(object $fee): string
    {
        $paidAmount = (float) ($fee->paid_amount ?? 0);
        $amount = (float) ($fee->amount ?? 0);
        if ($paidAmount > 0 && $paidAmount + 0.00001 < $amount) {
            return 'Partial Payment';
        }
        if (strtolower((string) $fee->status) !== 'paid') {
            return strtolower((string) $fee->status) === 'overdue' || ($fee->due_date && Carbon::parse($fee->due_date)->isBefore(today()))
                ? 'Overdue'
                : 'Unpaid';
        }

        $paymentMethod = $fee->payment_method ?? (! empty($fee->gcash_reference) ? 'gcash' : 'cash');

        return $paymentMethod === 'gcash' ? 'Paid in GCash' : 'Paid in Cash';
    }

    private function saveNotifiedRecord(string $table,array $data): int {
        return DB::transaction(function()use($table,$data){
            $id=DB::table($table)->insertGetId($data);
            app(\App\Services\RecordEmailNotifications::class)->send($table,DB::table($table)->find($id),null,auth()->user());
            return $id;
        });
    }
    private function updateNotifiedRecord(string $table,int $id,array $data): void {
        DB::transaction(function()use($table,$id,$data){
            $before=DB::table($table)->lockForUpdate()->find($id);
            abort_unless($before,404);
            DB::table($table)->where('id',$id)->update($data);
            if(isset($data['status']) && $before->status!==$data['status']){
                app(\App\Services\RecordEmailNotifications::class)->send($table,DB::table($table)->find($id),$before->status,auth()->user());
            }
        });
    }
    private function ref(string $prefix): string { return $prefix.'-'.now()->format('Ymd').'-'.strtoupper(substr(bin2hex(random_bytes(4)),0,6)); }
    private function maintenanceComplaintRef(): string {
        $timestamp=now()->copy();
        do {
            $reference='MC-'.$timestamp->format('ymdHis');
            $timestamp->addSecond();
        } while(DB::table('complaints')->where('complaint_no',$reference)->exists());
        return $reference;
    }
    private function neighbourhoodComplaintRef(): string {
        $timestamp=now()->copy();
        do {
            $reference='NC-'.$timestamp->format('ymdHis');
            $timestamp->addSecond();
        } while(DB::table('tbl_neigbor_complaint')->where('complaint_no',$reference)->exists());
        return $reference;
    }
    private function jobOrderRef(): string {
        $timestamp=now()->copy();
        do {
            $reference='JO-'.$timestamp->format('ymdHis');
            $timestamp->addSecond();
        } while(DB::table('job_orders')->where('job_no',$reference)->exists());
        return $reference;
    }
    public function dashboard(Request $r) {
        if($r->user()->role==='admin')return $this->adminDashboard($r);
        if($r->user()->role==='president')return $this->presidentDashboard($r);
        if($r->user()->role==='homeowner')return $this->homeownerDashboard($r);
        $complaints=DB::table('complaints'); if($r->user()->role==='homeowner')$complaints->where('requester_id',$r->user()->id);
        return view('dashboard',['stats'=>['Open maintenance complaints'=>(clone $complaints)->whereNotIn('status',['closed','rejected','cancelled','declined'])->count(),'Active jobs'=>DB::table('job_orders')->whereNotIn('status',['completed','verified','cancelled'])->count(),'Inventory items'=>DB::table('inventory_items')->where('is_active',1)->count(),'Low stock'=>DB::table('inventory_items')->whereColumn('quantity','<=','reorder_level')->count()],'recent'=>$complaints->latest()->get()]);
    }
    private function homeownerDashboard(Request $r) {
        $filters=$r->validate(['submitted_search'=>'nullable|string|max:255','maintenance_search'=>'nullable|string|max:255']);
        $submittedSearch=trim($filters['submitted_search'] ?? '');
        $maintenanceSearch=trim($filters['maintenance_search'] ?? '');
        $collected=(float)DB::table('tbl_monthly_fee')->sum('paid_amount');
        $activityCosts=$this->totalCommunityExpenses();
        $pendingFees=(float)DB::table('tbl_monthly_fee')->where('user_id',$r->user()->id)
            ->whereIn(DB::raw('LOWER(status)'),['unpaid','overdue','partial'])
            ->sum(DB::raw('amount - paid_amount'));
        $submittedComplaints=DB::table('tbl_neigbor_complaint')->where('requester_id',$r->user()->id)
            ->when($submittedSearch !== '',fn($query)=>$query->where(function($search)use($submittedSearch){
                $search->where('complaint_no','like','%'.$submittedSearch.'%')->orWhere('title','like','%'.$submittedSearch.'%')->orWhere('location','like','%'.$submittedSearch.'%');
            }))
            ->latest('id')->paginate(10,['*'],'submitted_page')->withQueryString();
        $maintenanceComplaints=DB::table('complaints as c')->where('c.requester_id',$r->user()->id)
            ->when($maintenanceSearch !== '',fn($query)=>$query->where(function($search)use($maintenanceSearch){
                $search->where('c.complaint_no','like','%'.$maintenanceSearch.'%')->orWhere('c.title','like','%'.$maintenanceSearch.'%')->orWhere('c.location','like','%'.$maintenanceSearch.'%');
            }))
            ->select('c.*')->addSelect(['job_status'=>DB::table('job_orders as j')->select('j.status')
                ->whereColumn('j.complaint_id','c.id')->latest('j.id')->limit(1)])
            ->latest('c.id')->paginate(10,['*'],'maintenance_page')->withQueryString();
        $building=DB::table('users as u')->join('building_rooms as br','br.id','=','u.room_id')
            ->join('building_floors as bf','bf.id','=','br.floor_id')->join('residential_buildings as b','b.id','=','bf.building_id')
            ->where('u.id',$r->user()->id)->select('b.id','b.name')->first();
        $announcements=DB::table('announcements as a')->leftJoin('residential_buildings as b','b.id','=','a.building_id')
            ->join('users as u','u.id','=','a.created_by')->where(fn($query)=>$query->whereNull('a.building_id')->orWhere('a.building_id',$building?->id ?? 0))
            ->select('a.title','a.message','a.created_at','b.name as building_name','u.name as author')->latest('a.id')->limit(5)->get();
        return view('homeowner.dashboard',compact('collected','activityCosts','pendingFees','submittedComplaints','maintenanceComplaints','submittedSearch','maintenanceSearch','announcements')
            +['availableFunds'=>$collected-$activityCosts]);
    }
    private function adminDashboard(Request $r) {
        return $this->communityDashboard($r, false);
    }
    private function presidentDashboard(Request $r) {
        return $this->communityDashboard($r, true);
    }
    private function totalCommunityExpenses(?int $createdBy = null): float {
        $activityCosts = (float) DB::table('president_activities')
            ->when($createdBy, fn ($query) => $query->where('created_by', $createdBy))
            ->sum('cost');
        $reportCosts = (float) DB::table('president_expenses')
            ->when($createdBy, fn ($query) => $query->where('created_by', $createdBy))
            ->sum('total_amount');

        return $activityCosts + $reportCosts;
    }
    private function totalCommunityExpensesLocked(?int $createdBy = null): float {
        $activityCosts = (float) DB::table('president_activities')
            ->when($createdBy, fn ($query) => $query->where('created_by', $createdBy))
            ->lockForUpdate()->get(['cost'])->sum('cost');
        $reportCosts = (float) DB::table('president_expenses')
            ->when($createdBy, fn ($query) => $query->where('created_by', $createdBy))
            ->lockForUpdate()->get(['total_amount'])->sum('total_amount');

        return $activityCosts + $reportCosts;
    }
    private function recentCommunityExpenses(?int $createdBy = null) {
        $activities = DB::table('president_activities as a')->join('users as u','u.id','=','a.created_by')
            ->when($createdBy, fn ($query) => $query->where('a.created_by', $createdBy))
            ->select('a.id', 'a.title', 'a.description', 'a.activity_date', 'a.cost', 'u.name as created_by_name')
            ->get()->map(fn ($activity) => (object) [
                'id' => 'activity-'.$activity->id,
                'title' => $activity->title,
                'description' => $activity->description,
                'activity_date' => $activity->activity_date,
                'cost' => $activity->cost,
                'created_by_name' => $activity->created_by_name,
            ]);
        $expenseReports = DB::table('president_expenses as e')->join('users as u','u.id','=','e.created_by')
            ->when($createdBy, fn ($query) => $query->where('e.created_by', $createdBy))
            ->select('e.id', 'e.purpose', 'e.other_purpose', 'e.expense_date', 'e.total_amount', 'u.name as created_by_name')
            ->get();
        $lineDescriptions = DB::table('president_expense_lines')
            ->whereIn('expense_id', $expenseReports->pluck('id'))
            ->orderBy('id')->get()->groupBy('expense_id')
            ->map(fn ($lines) => $lines->pluck('description')->implode('; '));

        return $activities->concat($expenseReports->map(fn ($expense) => (object) [
            'id' => 'expense-'.$expense->id,
            'title' => $expense->purpose === 'other' ? $expense->other_purpose : Str::headline($expense->purpose),
            'description' => $lineDescriptions->get($expense->id) ?: 'Expenses Collected report',
            'activity_date' => $expense->expense_date,
            'cost' => $expense->total_amount,
            'created_by_name' => $expense->created_by_name,
        ]))->sortByDesc('activity_date')->values();
    }
    private function collectedCommunityFunds(bool $lock = false): float {
        $query = DB::table('tbl_monthly_fee as f')->join('users as u', 'u.id', '=', 'f.user_id');
        if ($lock) {
            $query->lockForUpdate();
        }

        return (float) $query->get(['f.paid_amount'])->sum('paid_amount');
    }
    private function assertCanRecordCommunityExpenses(User $user): void {
        abort_unless($user->hasRole('president'), 403);
    }
    private function assertCanViewCommunityExpenses(User $user): void {
        abort_unless($user->hasRole('admin', 'president'), 403);
    }
    private function communityDashboard(Request $r, bool $president) {
        $buildingId = $president ? DB::table('residential_buildings')->where('president_id', $r->user()->id)->value('id') : null;
        $paidFees=DB::table('tbl_monthly_fee as f');
        if ($president) {
            $paidFees->join('users as u', 'u.id', '=', 'f.user_id')
                ->join('building_rooms as br', 'br.id', '=', 'u.room_id')
                ->join('building_floors as bf', 'bf.id', '=', 'br.floor_id')
                ->where('bf.building_id', $buildingId ?? 0);
        }
        $collected=(float)(clone $paidFees)->sum('f.paid_amount');
        $activityCosts=$this->totalCommunityExpenses($president ? $r->user()->id : null);
        $complaintCount=(int)DB::table('tbl_neigbor_complaint as c')->join('users as u','u.id','=','c.requester_id')
            ->when($president, function ($query) use ($buildingId) {
                $query->join('building_rooms as br', 'br.id', '=', 'u.room_id')
                    ->join('building_floors as bf', 'bf.id', '=', 'br.floor_id')
                    ->where('bf.building_id', $buildingId ?? 0);
            })->count();
        $complaints=DB::table('tbl_neigbor_complaint as c')->join('users as u','u.id','=','c.requester_id')
            ->when($president, function ($query) use ($buildingId) {
                $query->join('building_rooms as br', 'br.id', '=', 'u.room_id')
                    ->join('building_floors as bf', 'bf.id', '=', 'br.floor_id')
                    ->where('bf.building_id', $buildingId ?? 0);
            })
            ->select('c.*','u.name as requester')
            ->addSelect([
                'evidence_id'=>$this->latestEvidenceId('neighbour_complaint','c.id'),
                'completion_evidence_id'=>$this->latestEvidenceId('neighbour_complaint_completion','c.id'),
            ])
            ->latest('c.id')->get();
        $unpaidFees=DB::table('tbl_monthly_fee as f')->join('users as u','u.id','=','f.user_id')
            ->when($president, function ($query) use ($buildingId) {
                $query->join('building_rooms as br', 'br.id', '=', 'u.room_id')
                    ->join('building_floors as bf', 'bf.id', '=', 'br.floor_id')
                    ->where('bf.building_id', $buildingId ?? 0);
            })
            ->whereIn(DB::raw('LOWER(f.status)'),['unpaid','overdue','partial'])
            ->select('f.id','f.category','f.billing_month','f.amount','f.paid_amount','f.due_date','f.status','u.name as homeowner','u.unit_no')
            ->orderBy('f.due_date')->get();
        $activities=$this->recentCommunityExpenses($president ? $r->user()->id : null);
        $criticalStockItems=DB::table('inventory_items as i')->leftJoin('categories as c','c.id','=','i.category_id')
            ->where('i.is_active',1)->whereColumn('i.quantity','<=','i.reorder_level')
            ->select('i.sku','i.name','i.quantity','i.reorder_level','i.unit','c.name as category')->orderBy('i.quantity')->orderBy('i.name')->get();
        $maintenanceComplaints=DB::table('complaints as c')->join('users as u','u.id','=','c.requester_id')
            ->select('c.id','c.complaint_no','c.title','c.description','c.priority','c.location','c.status','c.created_at','u.name as requester')->latest('c.id')->limit(10)->get();
        return view('president.dashboard',compact('collected','activityCosts','complaintCount','complaints','unpaidFees','activities','criticalStockItems','maintenanceComplaints')+[
            'availableFunds'=>$collected-$activityCosts,
            'dashboardTitle' => $president ? 'President Dashboard' : 'Administrator Dashboard',
            'showMaintenanceComplaints' => ! $president,
            'showStockCard' => ! $president,
            'canManageHomeownerComplaints' => true,
        ]);
    }
    public function complaints(Request $r) {
        $dateToRules=['nullable','date'];
        if($r->filled('date_from'))$dateToRules[]='after_or_equal:date_from';
        $filters=$r->validate([
            'date_from'=>'nullable|date',
            'date_to'=>$dateToRules,
            'location'=>'nullable|string|max:255',
            'requester_id'=>'nullable|integer|exists:users,id',
            'status'=>['nullable',Rule::in(['submitted','job_order','completed'])],
        ]);
        $q=DB::table('complaints as c')->join('users as u','u.id','=','c.requester_id')->leftJoin('categories as x','x.id','=','c.category_id')->select('c.*','u.name as requester','x.name as category')
            ->addSelect([
                'photo_id'=>$this->latestEvidenceId('complaint','c.id'),
                'job_id'=>DB::table('job_orders as j')->select('j.id')->whereColumn('j.complaint_id','c.id')->latest('j.id')->limit(1),
                'job_status'=>DB::table('job_orders as j')->select('j.status')->whereColumn('j.complaint_id','c.id')->latest('j.id')->limit(1),
                'completion_evidence_id'=>DB::table('tbl_evidence as e')->select('e.id')
                    ->join('job_orders as j','j.id','=','e.record_id')
                    ->where('e.record_type','job_order')
                    ->whereColumn('j.complaint_id','c.id')
                    ->whereIn('j.status',['completed','verified'])
                    ->latest('e.id')->limit(1),
            ]);
        if($r->user()->role==='homeowner')$q->where('c.requester_id',$r->user()->id);
        if(!empty($filters['date_from']))$q->whereDate('c.created_at','>=',$filters['date_from']);
        if(!empty($filters['date_to']))$q->whereDate('c.created_at','<=',$filters['date_to']);
        if(!empty($filters['location']))$q->where('c.location','like','%'.trim($filters['location']).'%');
        if(!empty($filters['requester_id']))$q->where('c.requester_id',$filters['requester_id']);
        if(!empty($filters['status'])){
            if($filters['status']==='submitted')$q->where('c.status','submitted')->whereNotExists(fn($job)=>$job->selectRaw('1')->from('job_orders as filtered_job')->whereColumn('filtered_job.complaint_id','c.id'));
            elseif($filters['status']==='completed')$q->whereExists(fn($job)=>$job->selectRaw('1')->from('job_orders as filtered_job')->whereColumn('filtered_job.complaint_id','c.id')->whereIn('filtered_job.status',['completed','verified']));
            else $q->whereExists(fn($job)=>$job->selectRaw('1')->from('job_orders as filtered_job')->whereColumn('filtered_job.complaint_id','c.id')->whereNotIn('filtered_job.status',['completed','verified']));
        }
        $requesters=DB::table('users as u')->join('complaints as c','c.requester_id','=','u.id')->select('u.id','u.name')->distinct()->orderBy('u.name');
        if($r->user()->role==='homeowner')$requesters->where('u.id',$r->user()->id);
        $roomChoices=$this->roomChoices();
        $defaultComplaintUnit=$r->user()->room_id
            ? $roomChoices->firstWhere('id',$r->user()->room_id)?->room_no
            : $r->user()->unit_no;
        return view('complaints.index',[
            'complaints'=>$q->orderByDesc('c.created_at')->orderByDesc('c.id')->paginate(20)->withQueryString(),
            'requesters'=>$requesters->get(),
            'roomChoices'=>$roomChoices,
            'defaultComplaintUnit'=>$defaultComplaintUnit,
        ]);
    }
    public function storeComplaint(Request $r) {
        $d=$r->validate(['location'=>'required|max:255','description'=>'required|max:5000','evidence'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:5120'],['evidence.max'=>'Photo evidence must not exceed 5 MB.']);
        $file=$r->file('evidence'); unset($d['evidence']);
        DB::transaction(function()use($d,$file,$r){
            $id=$this->saveNotifiedRecord('complaints',[...$d,'title'=>'Maintenance complaint','complaint_no'=>$this->maintenanceComplaintRef(),'requester_id'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            if($file)$this->storeEvidence($file,'complaint',$id,$r->user()->id);
        });
        return back()->with('success','Maintenance complaint submitted.');
    }
    public function reviewComplaint(Request $r,int $id) {
        $d=$r->validate(['status'=>'required|in:under_review,approved,rejected,closed','review_notes'=>'nullable|max:1000']); $this->updateNotifiedRecord('complaints',$id,[...$d,'reviewed_by'=>$r->user()->id,'reviewed_at'=>now(),'updated_at'=>now()]); return back()->with('success','Complaint reviewed.');
    }
    public function declineComplaint(Request $r,int $id) {
        $complaint=DB::table('complaints')->where('id',$id)->where('requester_id',$r->user()->id)->first();
        abort_unless($complaint,403);
        if($complaint->status!=='submitted' || DB::table('job_orders')->where('complaint_id',$id)->exists()){
            throw ValidationException::withMessages(['complaint'=>'Only a submitted complaint without a job order can be declined.']);
        }
        $this->updateNotifiedRecord('complaints',$id,['status'=>'declined','updated_at'=>now()]);
        return back()->with('success','Complaint declined.');
    }
    public function neighbourhoodComplaints(Request $r) {
        $dateToRules=['nullable','date'];
        if($r->filled('date_from'))$dateToRules[]='after_or_equal:date_from';
        $filters=$r->validate([
            'date_from'=>'nullable|date',
            'date_to'=>$dateToRules,
            'location'=>'nullable|string|max:255',
            'requester_id'=>'nullable|integer|exists:users,id',
            'status'=>['nullable',Rule::in(['submitted','completed'])],
        ]);
        $q=DB::table('tbl_neigbor_complaint as c')->join('users as u','u.id','=','c.requester_id')->select('c.*','u.name as requester')
            ->addSelect([
                'evidence_id'=>$this->latestEvidenceId('neighbour_complaint','c.id'),
                'completion_evidence_id'=>$this->latestEvidenceId('neighbour_complaint_completion','c.id'),
            ]);
        if($r->user()->role==='homeowner')$q->where('c.requester_id',$r->user()->id);
        if(!empty($filters['date_from']))$q->whereDate('c.created_at','>=',$filters['date_from']);
        if(!empty($filters['date_to']))$q->whereDate('c.created_at','<=',$filters['date_to']);
        if(!empty($filters['location']))$q->where('c.location','like','%'.trim($filters['location']).'%');
        if(!empty($filters['requester_id']))$q->where('c.requester_id',$filters['requester_id']);
        if(!empty($filters['status'])){
            if($filters['status']==='completed')$q->whereIn('c.status',['completed','resolved']);
            else $q->where('c.status','submitted');
        }
        $requesters=DB::table('users as u')->join('tbl_neigbor_complaint as c','c.requester_id','=','u.id')->select('u.id','u.name')->distinct()->orderBy('u.name');
        if($r->user()->role==='homeowner')$requesters->where('u.id',$r->user()->id);
        $roomChoices=$this->roomChoices();
        $defaultComplaintUnit=$r->user()->room_id
            ? $roomChoices->firstWhere('id',$r->user()->room_id)?->room_no
            : $r->user()->unit_no;
        return view('neighbourhood-complaints.index',[
            'complaints'=>$q->orderByDesc('c.created_at')->orderByDesc('c.id')->paginate(20)->withQueryString(),
            'requesters'=>$requesters->get(),
            'roomChoices'=>$roomChoices,
            'defaultComplaintUnit'=>$defaultComplaintUnit,
        ]);
    }
    public function storeNeighbourhoodComplaint(Request $r) {
        $d=$r->validate(['location'=>'required|max:255','description'=>'required|max:5000','evidence'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:5120'],['evidence.max'=>'Photo evidence must not exceed 5 MB.']);
        $file=$r->file('evidence'); unset($d['evidence']);
        DB::transaction(function()use($d,$file,$r){
            $id=$this->saveNotifiedRecord('tbl_neigbor_complaint',[...$d,'title'=>'Homeowner complaint','complaint_no'=>$this->neighbourhoodComplaintRef(),'requester_id'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            if($file)$this->storeEvidence($file,'neighbour_complaint',$id,$r->user()->id);
        });
        return back()->with('success','Homeowner complaint submitted.');
    }
    public function reviewNeighbourhoodComplaint(Request $r,int $id) {
        $d=$r->validate(['status'=>'required|in:under_review,rejected','review_notes'=>'nullable|max:2000']);
        $this->updateNotifiedRecord('tbl_neigbor_complaint',$id,[...$d,'reviewed_by'=>$r->user()->id,'reviewed_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Homeowner complaint updated.');
    }
    public function declineNeighbourhoodComplaint(Request $r,int $id) {
        $complaint=DB::table('tbl_neigbor_complaint')->where('id',$id)->where('requester_id',$r->user()->id)->first();
        abort_unless($complaint,403);
        if($complaint->status!=='submitted'){
            throw ValidationException::withMessages(['complaint'=>'Only an ongoing complaint can be declined.']);
        }
        $this->updateNotifiedRecord('tbl_neigbor_complaint',$id,['status'=>'declined','review_notes'=>'Declined by homeowner.','reviewed_by'=>$r->user()->id,'reviewed_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Complaint declined.');
    }
    public function completeNeighbourhoodComplaint(Request $r,int $id) {
        $d=$r->validate(['review_notes'=>'nullable|string|max:2000','evidence'=>'required|image|mimes:jpg,jpeg,png,webp|max:5120'],['evidence.max'=>'Photo evidence must not exceed 5 MB.']);
        $complaint=DB::table('tbl_neigbor_complaint')->find($id);
        abort_unless($complaint,404);
        if(in_array(strtolower((string)$complaint->status),['completed','resolved'],true))throw ValidationException::withMessages(['status'=>'This homeowner complaint is already completed.']);
        $file=$r->file('evidence');
        DB::transaction(function()use($d,$file,$id,$r){
            $this->updateNotifiedRecord('tbl_neigbor_complaint',$id,['status'=>'completed','review_notes'=>$d['review_notes']??null,'reviewed_by'=>$r->user()->id,'reviewed_at'=>now(),'updated_at'=>now()]);
            $this->storeEvidence($file,'neighbour_complaint_completion',$id,$r->user()->id);
        });
        return back()->with('success','Homeowner complaint completed.');
    }
    public function storePresidentActivity(Request $r) {
        $d=$r->validate(['title'=>'required|string|max:255','description'=>'nullable|string|max:2000','activity_date'=>'required|date','cost'=>'required|numeric|min:0.01']);
        DB::transaction(function()use($d,$r){
            $collected=(float)DB::table('tbl_monthly_fee')->lockForUpdate()->get(['paid_amount'])->sum('paid_amount');
            $spent=$this->totalCommunityExpensesLocked();
            if((float)$d['cost']>$collected-$spent)throw ValidationException::withMessages(['cost'=>'Activity cost cannot exceed the available funds.']);
            DB::table('president_activities')->insert([...$d,'created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
        });
        return back()->with('success','President activity created and its cost deducted from available funds.');
    }
    public function jobs(Request $r) {
        if($r->user()->role==='maintenance')return $this->maintenanceJobDashboard($r);
        $dateToRules=['nullable','date'];
        if($r->filled('date_from'))$dateToRules[]='after_or_equal:date_from';
        $filters=$r->validate([
            'date_from'=>'nullable|date',
            'date_to'=>$dateToRules,
            'status'=>['nullable',Rule::in(['job_order','completed'])],
            'requester_id'=>'nullable|integer|exists:users,id',
            'location'=>'nullable|string|max:255',
        ]);
        $latestJobId=fn()=>DB::table('job_orders as j')->select('j.id')->whereColumn('j.complaint_id','c.id')->latest('j.id')->limit(1);
        $q=DB::table('complaints as c')->join('users as requester','requester.id','=','c.requester_id')
            ->select('c.id','c.complaint_no','c.location','c.description','c.status','c.created_at','requester.name as requester')
            ->addSelect([
                'photo_id'=>$this->latestEvidenceId('complaint','c.id'),
                'job_id'=>$latestJobId(),
                'job_no'=>DB::table('job_orders as j')->select('j.job_no')->whereColumn('j.complaint_id','c.id')->latest('j.id')->limit(1),
                'job_status'=>DB::table('job_orders as j')->select('j.status')->whereColumn('j.complaint_id','c.id')->latest('j.id')->limit(1),
                'technician_type'=>DB::table('job_orders as j')->select('j.technician_type')->whereColumn('j.complaint_id','c.id')->latest('j.id')->limit(1),
                'other_technician'=>DB::table('job_orders as j')->select('j.other_technician')->whereColumn('j.complaint_id','c.id')->latest('j.id')->limit(1),
                'assigned_technician'=>DB::table('job_orders as j')->join('users as technician','technician.id','=','j.assigned_to')->select('technician.name')->whereColumn('j.complaint_id','c.id')->latest('j.id')->limit(1),
                'completion_evidence_id'=>DB::table('tbl_evidence as e')->select('e.id')
                    ->join('job_orders as j','j.id','=','e.record_id')
                    ->where('e.record_type','job_order')->whereColumn('j.complaint_id','c.id')
                    ->whereIn('j.status',['completed','verified'])->latest('e.id')->limit(1),
            ]);
        if($r->user()->role==='maintenance')$q->whereExists(fn($job)=>$job->selectRaw('1')->from('job_orders as assigned_job')->whereColumn('assigned_job.complaint_id','c.id')->where('assigned_job.assigned_to',$r->user()->id));
        if(!empty($filters['date_from']))$q->whereDate('c.created_at','>=',$filters['date_from']);
        if(!empty($filters['date_to']))$q->whereDate('c.created_at','<=',$filters['date_to']);
        if(!empty($filters['requester_id']))$q->where('c.requester_id',$filters['requester_id']);
        if(!empty($filters['location']))$q->where('c.location','like','%'.trim($filters['location']).'%');
        if(!empty($filters['status'])){
            if($filters['status']==='completed')$q->whereExists(fn($job)=>$job->selectRaw('1')->from('job_orders as filtered_job')->whereColumn('filtered_job.complaint_id','c.id')->whereIn('filtered_job.status',['completed','verified']));
            else $q->whereExists(fn($job)=>$job->selectRaw('1')->from('job_orders as filtered_job')->whereColumn('filtered_job.complaint_id','c.id')->whereNotIn('filtered_job.status',['completed','verified']));
        }
        return view('jobs.index',[
            'complaints'=>$q->orderByDesc('c.created_at')->orderByDesc('c.id')->paginate(20)->withQueryString(),
            'requesters'=>DB::table('users as u')->join('complaints as c','c.requester_id','=','u.id')->select('u.id','u.name')->distinct()->orderBy('u.name')->get(),
        ]);
    }
    private function maintenanceJobDashboard(Request $r) {
        $dateToRules=['nullable','date'];
        if($r->filled('date_from'))$dateToRules[]='after_or_equal:date_from';
        $filters=$r->validate([
            'date_from'=>'nullable|date',
            'date_to'=>$dateToRules,
            'status'=>['nullable',Rule::in(['job_order','completed'])],
            'location'=>'nullable|string|max:255',
        ]);
        $q=DB::table('job_orders as j')->join('complaints as c','c.id','=','j.complaint_id')->join('users as technician','technician.id','=','j.assigned_to')
            ->select('j.id','j.job_no','j.status','j.assigned_to','j.technician_type','j.other_technician','j.created_at','j.completed_at','j.completion_notes','c.status as complaint_status','c.location','c.description','technician.name as assigned_technician')
            ->addSelect([
                'photo_id'=>$this->latestEvidenceId('complaint','c.id'),
                'completion_evidence_id'=>$this->latestEvidenceId('job_order','j.id'),
            ]);
        if(!empty($filters['date_from']))$q->whereDate('j.created_at','>=',$filters['date_from']);
        if(!empty($filters['date_to']))$q->whereDate('j.created_at','<=',$filters['date_to']);
        if(!empty($filters['location']))$q->where('c.location','like','%'.trim($filters['location']).'%');
        if(!empty($filters['status'])){
            if($filters['status']==='completed')$q->whereIn('j.status',['completed','verified']);
            else $q->whereNotIn('j.status',['completed','verified','cancelled']);
        }
        return view('jobs.maintenance-dashboard',[
            'jobs'=>$q->orderByRaw("CASE WHEN j.status IN ('completed','verified','cancelled') THEN 1 ELSE 0 END")
                ->orderByDesc('j.id')->paginate(20)->withQueryString(),
        ]);
    }
    public function storeJob(Request $r) {
        $d=$r->validate(['complaint_id'=>'required|exists:complaints,id','technician_type'=>['required',Rule::in(['aircon','plumbing','electrical','others'])],'other_technician'=>'nullable|required_if:technician_type,others|string|max:100','instructions'=>'required|max:2000','scheduled_date'=>'required|date|after_or_equal:today']);
        if($d['technician_type']!=='others')$d['other_technician']=null;
        if(DB::table('job_orders')->where('complaint_id',$d['complaint_id'])->exists())throw ValidationException::withMessages(['complaint_id'=>'A job order already exists for this maintenance complaint.']);
        $complaint=DB::table('complaints')->find($d['complaint_id']);
        $technician=$this->technicianFor($d['technician_type']);
        if(!$technician)throw ValidationException::withMessages(['technician_type'=>'No active maintenance technician is available.']);
        DB::transaction(function()use($d,$complaint,$technician,$r){
            $this->saveNotifiedRecord('job_orders',[...$d,'assigned_to'=>$technician->id,'title'=>'Maintenance - '.$complaint->location,'job_no'=>$this->jobOrderRef(),'assigned_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            $this->updateNotifiedRecord('complaints',$d['complaint_id'],['status'=>'in_progress','updated_at'=>now()]);
        });
        return back()->with('success','Job order created.');
    }
    private function technicianFor(string $type): ?User {
        $keywords=match($type){'aircon'=>['aircon','air con','hvac'],'plumbing'=>['plumb'],'electrical'=>['elect'],'others'=>[]};
        $technicians=User::where('role','maintenance')->where('is_active',1);
        if(!$keywords)return $technicians->orderBy('name')->first();
        $specialist=(clone $technicians)->where(function($q)use($keywords){foreach($keywords as $keyword)$q->orWhere('name','like','%'.$keyword.'%');})->first();
        return $specialist??$technicians->orderBy('name')->first();
    }
    public function updateJob(Request $r,int $id) {
        $existingJob=DB::table('job_orders')->find($id);
        abort_unless($existingJob,404);
        abort_if($r->user()->role==='maintenance' && (int)$existingJob->assigned_to!==$r->user()->id,403);
        $d=$r->validate(['status'=>'required|in:accepted,in_progress,on_hold,completed,verified,cancelled','completion_notes'=>'nullable|max:2000','evidence'=>'required_if:status,completed|image|mimes:jpg,jpeg,png,webp|max:5120'],['evidence.max'=>'Photo evidence must not exceed 5 MB.']);
        $file=$r->file('evidence'); unset($d['evidence']);
        $extra=[]; if($d['status']==='in_progress')$extra['started_at']=now(); if($d['status']==='completed')$extra['completed_at']=now();
        DB::transaction(function()use($d,$extra,$id,$r,$file){
            $job=DB::table('job_orders')->select('complaint_id')->find($id);
            abort_unless($job,404);
            $this->updateNotifiedRecord('job_orders',$id,[...$d,...$extra,'updated_at'=>now()]);
            DB::table('maintenance_logs')->insert(['job_order_id'=>$id,'user_id'=>$r->user()->id,'status'=>$d['status'],'notes'=>$d['completion_notes']??null,'created_at'=>now(),'updated_at'=>now()]);
            if($file)$this->storeEvidence($file,'job_order',$id,$r->user()->id);
            if($job->complaint_id && in_array($d['status'],['completed','verified'],true))$this->updateNotifiedRecord('complaints',$job->complaint_id,['status'=>'completed','updated_at'=>now()]);
        });
        return back()->with('success','Job status updated.');
    }
    public function completeJob(Request $r,int $id) {
        $job=DB::table('job_orders')->find($id);
        abort_unless($job,404);
        abort_unless((int)$job->assigned_to===$r->user()->id,403);
        if(in_array(strtolower((string)$job->status),['completed','verified'],true))throw ValidationException::withMessages(['status'=>'This job order is already completed.']);
        $d=$r->validate([
            'date_completed'=>'required|date|before_or_equal:today',
            'action_taken'=>'required|string|max:2000',
            'evidence'=>'required|image|mimes:jpg,jpeg,png,webp|max:5120',
        ],['evidence.max'=>'Photo evidence must not exceed 5 MB.']);
        $file=$r->file('evidence');
        DB::transaction(function()use($job,$id,$r,$d,$file){
            $this->updateNotifiedRecord('job_orders',$id,['status'=>'completed','completed_at'=>$d['date_completed'],'completion_notes'=>$d['action_taken'],'updated_at'=>now()]);
            DB::table('maintenance_logs')->insert(['job_order_id'=>$id,'user_id'=>$r->user()->id,'status'=>'completed','notes'=>$d['action_taken'],'created_at'=>now(),'updated_at'=>now()]);
            $this->storeEvidence($file,'job_order',$id,$r->user()->id);
            if($job->complaint_id)$this->updateNotifiedRecord('complaints',$job->complaint_id,['status'=>'completed','updated_at'=>now()]);
        });
        return back()->with('success','Job order completed.');
    }
    public function showEvidence(Request $r,int $id): Response {
        $evidence=DB::table('tbl_evidence')->find($id);
        abort_unless($evidence,404);
        abort_unless($this->canViewEvidence($r,$evidence),403);
        return response($evidence->file_data,200,[
            'Content-Type'=>$evidence->mime_type,
            'Content-Length'=>(string)$evidence->file_size,
            'Content-Disposition'=>'inline; filename="'.addcslashes(basename($evidence->original_name),'"\\').'"',
            'X-Content-Type-Options'=>'nosniff',
            'Cache-Control'=>'private, max-age=3600',
        ]);
    }
    private function latestEvidenceId(string $recordType,string $recordColumn) {
        return DB::table('tbl_evidence')->select('id')->where('record_type',$recordType)->whereColumn('record_id',$recordColumn)->latest('id')->limit(1);
    }
    private function storeEvidence($file,string $recordType,int $recordId,int $userId): void {
        $originalName=preg_replace('/[\x00-\x1F\x7F]/','',basename($file->getClientOriginalName()))?:'evidence';
        DB::table('tbl_evidence')->insert(['record_type'=>$recordType,'record_id'=>$recordId,'uploaded_by'=>$userId,'original_name'=>$originalName,'mime_type'=>$file->getMimeType(),'file_size'=>$file->getSize(),'file_data'=>$file->get(),'created_at'=>now(),'updated_at'=>now()]);
    }
    private function canViewEvidence(Request $r,object $evidence): bool {
        $user=$r->user();
        if ($evidence->record_type === 'expense_collected') {
            if ($user->hasRole('admin')) return true;
            return $user->hasRole('president') && DB::table('president_expenses')
                ->where('id', $evidence->record_id)
                ->where('created_by', $user->id)
                ->exists();
        }
        if($user->hasRole('admin','president'))return true;
        if($user->role==='maintenance')return match($evidence->record_type){
            'complaint'=>DB::table('complaints as c')->where('c.id',$evidence->record_id)->whereExists(fn($job)=>$job->selectRaw('1')->from('job_orders as j')->whereColumn('j.complaint_id','c.id'))->exists(),
            'job_order'=>DB::table('job_orders')->where('id',$evidence->record_id)->exists(),
            default=>false,
        };
        return match($evidence->record_type){
            'complaint'=>DB::table('complaints as c')->where('c.id',$evidence->record_id)
                ->where(fn($q)=>$q->where('c.requester_id',$user->id)->orWhereExists(fn($job)=>$job->selectRaw('1')->from('job_orders as j')->whereColumn('j.complaint_id','c.id')->where('j.assigned_to',$user->id)))->exists(),
            'neighbour_complaint'=>DB::table('tbl_neigbor_complaint')->where('id',$evidence->record_id)->where('requester_id',$user->id)->exists(),
            'neighbour_complaint_completion'=>DB::table('tbl_neigbor_complaint')->where('id',$evidence->record_id)->where('requester_id',$user->id)->exists(),
            'job_order'=>DB::table('job_orders as j')->leftJoin('complaints as c','c.id','=','j.complaint_id')->where('j.id',$evidence->record_id)
                ->where(fn($q)=>$q->where('j.assigned_to',$user->id)->orWhere('c.requester_id',$user->id))->exists(),
            'lost_found_post'=>$user->hasRole('homeowner') && DB::table('lost_found_posts')->where('id',$evidence->record_id)->where('status','<>','hidden')->exists(),
            default=>false,
        };
    }
    public function inventory(Request $r) {
        $categories=DB::table('categories')->where('type','inventory')->orderBy('name')->get();
        $categories->each(function($category){
            $category->sku_prefix=$this->skuPrefix($category);
            $category->next_sku=$this->nextSku($category->sku_prefix);
        });
        $itemsQuery=DB::table('inventory_items as i')->leftJoin('categories as c','c.id','=','i.category_id')->select('i.*','c.name as category')->where('i.is_active',1);
        if($r->filled('category'))$itemsQuery->where('i.category_id',$r->integer('category'));
        if($r->filled('item')){
            $search=trim($r->string('item')->toString());
            $itemsQuery->where(fn($q)=>$q->where('i.name','like',"%{$search}%")->orWhere('i.sku','like',"%{$search}%")->orWhere('i.brand','like',"%{$search}%"));
        }
        $items=$itemsQuery->orderBy('i.name')->paginate(20)->withQueryString();
        $categorySummary=DB::table('inventory_items as i')->leftJoin('categories as c','c.id','=','i.category_id')
            ->selectRaw("COALESCE(c.name, 'Uncategorized') as category, COALESCE(SUM(i.quantity),0) as on_hand, COALESCE(SUM(i.reorder_level),0) as reorder")
            ->where('i.is_active',1)->groupBy('c.id','c.name')->orderBy('category')->get();
        return view('inventory.index',[
            'items'=>$items,
            'categories'=>$categories,
            'categorySummary'=>$categorySummary,
        ]);
    }
    public function stockTransaction() {
        return view('inventory.stock-transaction',[
            'stockItems'=>DB::table('inventory_items')->where('is_active',1)->orderBy('name')->get(),
            'stockSubmissionToken'=>(string) Str::uuid(),
        ]);
    }
    public function inventoryHistory(int $id) {
        $item=DB::table('inventory_items')->where('is_active',1)->find($id);
        abort_unless($item,404);
        $transactions=DB::table('stock_transactions as s')->leftJoin('users as u','u.id','=','s.performed_by')
            ->where('s.item_id',$id)->select('s.reference_no','s.transaction_type','s.quantity','s.remarks','s.stocked_at','s.requester_name','s.requester_department','s.created_at','u.name as performed_by')
            ->latest('s.id')->get();
        return response()->json(['item'=>['sku'=>$item->sku,'name'=>$item->name,'unit'=>$item->unit],'transactions'=>$transactions]);
    }
    public function storeItem(Request $r) {
        $d=$r->validate(['name'=>'required|max:255','brand'=>'required|max:100','category_id'=>['required',Rule::exists('categories','id')->where(fn($q)=>$q->where('type','inventory'))],'unit'=>'required|max:30','location'=>['required',Rule::in(array_map(fn (int $bin) => 'Bin '.$bin, range(1, 20)))],'reorder_level'=>'required|numeric|min:0']);
        $d['unit_cost']=0;
        DB::transaction(function()use(&$d,$r){
            $category=DB::table('categories')->find($d['category_id']);
            if(!$category)throw ValidationException::withMessages(['category_id'=>'Selected category was not found.']);
            $d['sku']=$this->nextSku($this->skuPrefix($category),true);
            $id=DB::table('inventory_items')->insertGetId([...$d,'created_at'=>now(),'updated_at'=>now()]);
            app(\App\Services\LowStockNotifications::class)->send(DB::table('inventory_items')->find($id),null,$r->user()->id);
        });
        return back()->with('success','Item created.');
    }
    private function skuPrefix(object $category): string {
        return match(strtolower($category->type.'|'.$category->name)){
            'inventory|nails'=>'NAI',
            'inventory|cement'=>'CEM',
            'inventory|halloblacks'=>'HAL',
            'inventory|wires'=>'WIR',
            'inventory|fillets'=>'FIL',
            'maintenance|common area'=>'MCA',
            'maintenance|electrical'=>'MEL',
            'maintenance|plumbing'=>'MPL',
            'maintenance|structural'=>'MST',
            default=>throw ValidationException::withMessages(['category_id'=>'Selected category does not have an SKU prefix configured.']),
        };
    }
    private function nextSku(string $prefix,bool $lock=false): string {
        $query=DB::table('inventory_items')->where('sku','like',$prefix.'-%');
        if($lock)$query->lockForUpdate();
        $highest=$query->pluck('sku')->reduce(function($max,$sku)use($prefix){
            return preg_match('/^'.preg_quote($prefix,'/').'-(\d+)$/',$sku,$matches)?max($max,(int)$matches[1]):$max;
        },0);
        return sprintf('%s-%04d',$prefix,$highest+1);
    }
    public function stock(Request $r,StockService $stock) {
        $data=$r->validate([
            'transaction_type'=>'required|in:receive,issue',
            'stocked_at'=>['required_if:transaction_type,receive','nullable','date'],
            'requester_name'=>['required_if:transaction_type,issue','nullable','string','max:255'],
            'requester_department'=>['required_if:transaction_type,issue','nullable','string','max:255'],
            'remarks'=>'nullable|max:255',
            'request_token'=>'required|uuid',
            'items'=>'required|array|min:1',
            'items.*.item_id'=>['bail','required','distinct',Rule::exists('inventory_items','id')->where(fn($q)=>$q->where('is_active',1))],
            'items.*.quantity'=>'required|numeric|min:0.01',
        ]);
        try {
            $stock->transactBatch($data,$r->user()->id);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $exception) {
            if (! str_contains(strtolower($exception->getMessage()), 'request_token')) throw $exception;
            return back()->with('success','This stock transaction was already recorded.');
        }
        return back()->with('success','Stock transactions recorded.');
    }
    public function reports(Request $r) {
        $reportType=$r->validate(['report'=>['nullable',Rule::in(['inventory','maintenance'])]])['report'] ?? 'inventory';
        abort_if($r->user()->hasRole('inventory') && $reportType !== 'inventory', 403);
        $report=$reportType==='maintenance' ? $this->maintenanceReport($r) : $this->inventoryReport($r);
        return view($reportType==='maintenance' ? 'reports.maintenance' : 'reports.index',$report);
    }
    public function exportInventoryReport(Request $r,string $format,InventoryReportExporter $exporter) {
        abort_unless(in_array($format,['pdf','excel'],true),404);
        $reportType=$r->validate(['report'=>['nullable',Rule::in(['inventory','maintenance'])]])['report'] ?? 'inventory';
        abort_if($r->user()->hasRole('inventory') && $reportType !== 'inventory', 403);
        $report=$reportType==='maintenance' ? $this->maintenanceReport($r) : $this->inventoryReport($r);
        $filename=$reportType.'-report-'.$report['period'].'-'.$report['reportDate'];
        if($format==='pdf')return response($exporter->pdf($report),200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="'.$filename.'.pdf"']);
        return response($exporter->excel($report),200,['Content-Type'=>'application/vnd.ms-excel; charset=UTF-8','Content-Disposition'=>'attachment; filename="'.$filename.'.xls"']);
    }
    private function inventoryReport(Request $r): array {
        $filters=$r->validate(['period'=>['nullable',Rule::in(['daily','weekly','monthly'])],'report_date'=>'nullable|regex:/^\d{4}-\d{2}(-\d{2})?$/']);
        $period=$filters['period'] ?? 'daily';
        $inputDate=$filters['report_date'] ?? now()->format($period==='monthly'?'Y-m':'Y-m-d');
        if($period==='monthly' && preg_match('/^\d{4}-\d{2}$/',$inputDate))$inputDate.='-01';
        try {$anchor=Carbon::createFromFormat('Y-m-d',$inputDate);} catch(\Throwable) { throw ValidationException::withMessages(['report_date'=>'Choose a valid report date.']); }
        [$start,$end]=match($period){
            'weekly'=>[$anchor->copy()->startOfWeek(Carbon::MONDAY)->startOfDay(),$anchor->copy()->endOfWeek(Carbon::SUNDAY)->endOfDay()],
            'monthly'=>[$anchor->copy()->startOfMonth()->startOfDay(),$anchor->copy()->endOfMonth()->endOfDay()],
            default=>[$anchor->copy()->startOfDay(),$anchor->copy()->endOfDay()],
        };
        $transactions=DB::table('stock_transactions as s')->join('inventory_items as i','i.id','=','s.item_id')->leftJoin('categories as c','c.id','=','i.category_id')->leftJoin('users as u','u.id','=','s.performed_by')
            ->whereBetween('s.created_at',[$start,$end])->select('s.reference_no','s.transaction_type','s.quantity','s.remarks','s.created_at','i.sku','i.name as item_name','i.unit','c.name as category','u.name as performed_by')
            ->orderByDesc('s.created_at')->orderByDesc('s.id')->get();
        $incoming=['opening','receive','return','adjust_in'];
        $transactions->each(function($transaction)use($incoming){
            $transaction->quantity=(float)$transaction->quantity;
            $transaction->is_incoming=in_array($transaction->transaction_type,$incoming,true);
        });
        $movementSummary=$transactions->groupBy(fn($transaction)=>$transaction->category ?: 'Uncategorized')->map(function($rows,$category){
            return (object)['category'=>$category,'received'=>$rows->where('is_incoming',true)->sum('quantity'),'issued'=>$rows->where('is_incoming',false)->sum('quantity')];
        })->values();
        $trend=$transactions->groupBy(fn($transaction)=>Carbon::parse($transaction->created_at)->format('Y-m-d'))->sortKeys()->map(function($rows,$day){
            return (object)['date'=>$day,'received'=>$rows->where('is_incoming',true)->sum('quantity'),'issued'=>$rows->where('is_incoming',false)->sum('quantity')];
        })->values();
        $summary=[
            'transactions'=>$transactions->count(),
            'received'=>$transactions->where('is_incoming',true)->sum('quantity'),
            'issued'=>$transactions->where('is_incoming',false)->sum('quantity'),
            'on_hand'=>(float)DB::table('inventory_items')->where('is_active',1)->sum('quantity'),
        ];
        $labels=['daily'=>'Daily','weekly'=>'Weekly','monthly'=>'Monthly'];
        return ['reportType'=>'inventory','period'=>$period,'periodLabel'=>$labels[$period],'reportDate'=>$anchor->format('Y-m-d'),'reportInput'=>$period==='monthly'?$anchor->format('Y-m'):$anchor->format('Y-m-d'),'reportRange'=>$start->isSameDay($end)?$start->format('F j, Y'):$start->format('F j, Y').' - '.$end->format('F j, Y'),'transactions'=>$transactions,'movementSummary'=>$movementSummary,'trend'=>$trend,'summary'=>$summary];
    }
    private function maintenanceReport(Request $r): array {
        $filters=$r->validate(['period'=>['nullable',Rule::in(['daily','weekly','monthly'])],'report_date'=>'nullable|regex:/^\d{4}-\d{2}(-\d{2})?$/']);
        $period=$filters['period'] ?? 'daily';
        $inputDate=$filters['report_date'] ?? now()->format($period==='monthly'?'Y-m':'Y-m-d');
        if($period==='monthly' && preg_match('/^\d{4}-\d{2}$/',$inputDate))$inputDate.='-01';
        try {$anchor=Carbon::createFromFormat('Y-m-d',$inputDate);} catch(\Throwable) { throw ValidationException::withMessages(['report_date'=>'Choose a valid report date.']); }
        [$start,$end]=match($period){
            'weekly'=>[$anchor->copy()->startOfWeek(Carbon::MONDAY)->startOfDay(),$anchor->copy()->endOfWeek(Carbon::SUNDAY)->endOfDay()],
            'monthly'=>[$anchor->copy()->startOfMonth()->startOfDay(),$anchor->copy()->endOfMonth()->endOfDay()],
            default=>[$anchor->copy()->startOfDay(),$anchor->copy()->endOfDay()],
        };
        $jobs=DB::table('job_orders as j')->leftJoin('complaints as c','c.id','=','j.complaint_id')->leftJoin('users as u','u.id','=','j.assigned_to')
            ->whereBetween('j.created_at',[$start,$end])
            ->select('j.job_no','j.title','j.status','j.scheduled_date','j.completed_at','j.created_at','c.location','u.name as technician')
            ->orderByDesc('j.created_at')->orderByDesc('j.id')->get();
        $statusSummary=$jobs->groupBy(fn($job)=>str($job->status)->replace('_',' ')->title()->toString())->map(fn($rows,$status)=>(object)['status'=>$status,'count'=>$rows->count()])->values();
        $created=$jobs->groupBy(fn($job)=>Carbon::parse($job->created_at)->format('Y-m-d'))->map->count();
        $completed=$jobs->filter(fn($job)=>$job->completed_at && Carbon::parse($job->completed_at)->betweenIncluded($start,$end))->groupBy(fn($job)=>Carbon::parse($job->completed_at)->format('Y-m-d'))->map->count();
        $trend=$created->keys()->merge($completed->keys())->unique()->sort()->map(fn($day)=>(object)['date'=>$day,'created'=>(int)($created[$day] ?? 0),'completed'=>(int)($completed[$day] ?? 0)])->values();
        $summary=['jobs'=>$jobs->count(),'completed'=>$jobs->filter(fn($job)=>in_array($job->status,['completed','verified'],true))->count(),'in_progress'=>$jobs->filter(fn($job)=>in_array($job->status,['assigned','accepted','in_progress','on_hold'],true))->count()];
        $labels=['daily'=>'Daily','weekly'=>'Weekly','monthly'=>'Monthly'];
        return ['reportType'=>'maintenance','period'=>$period,'periodLabel'=>$labels[$period],'reportDate'=>$anchor->format('Y-m-d'),'reportInput'=>$period==='monthly'?$anchor->format('Y-m'):$anchor->format('Y-m-d'),'reportRange'=>$start->isSameDay($end)?$start->format('F j, Y'):$start->format('F j, Y').' - '.$end->format('F j, Y'),'jobs'=>$jobs,'statusSummary'=>$statusSummary,'trend'=>$trend,'summary'=>$summary];
    }
    public function users() {
        $users=User::query()->leftJoin('building_rooms as r','r.id','=','users.room_id')->leftJoin('building_floors as f','f.id','=','r.floor_id')->leftJoin('residential_buildings as b','b.id','=','f.building_id')
            ->select('users.*','b.name as resident_building')
            ->when(request()->user()->hasRole('president'),fn($query)=>$query->where('users.role','homeowner'))
            ->latest('users.id')->get();
        $presidentBuildings=DB::table('residential_buildings')->whereNotNull('president_id')->orderBy('name')->get()->groupBy('president_id')
            ->map(fn($buildings)=>$buildings->pluck('name')->unique()->join(', '));
        foreach($users as $user) {
            ModuleAccess::ensureFor($user);
            $user->assigned_building=$presidentBuildings->get($user->id) ?: $user->resident_building;
        }
        $paymentHistory = collect();
        if (request()->user()->hasRole('president')) {
            $paymentHistory = DB::table('tbl_monthly_fee as f')->leftJoin('users as approver', 'approver.id', '=', 'f.payment_approved_by')
                ->whereIn('f.user_id', $users->pluck('id'))
                ->select('f.user_id', 'f.billing_month', 'f.category', 'f.amount', 'f.paid_amount', 'f.due_date', 'f.status', 'f.payment_method', 'f.gcash_reference', 'f.paid_at', 'approver.name as recorded_by')
                ->orderByDesc('f.billing_month')->orderByDesc('f.id')->get()
                ->groupBy('user_id')->map(fn ($fees) => $fees->map(fn ($fee) => [
                    'month' => Carbon::parse($fee->billing_month)->format('F Y'),
                    'category' => self::feeCategoryLabel($fee->category),
                    'amount' => number_format((float) $fee->amount, 2),
                    'paid_amount' => number_format((float) $fee->paid_amount, 2),
                    'balance' => number_format(max(0, (float) $fee->amount - (float) $fee->paid_amount), 2),
                    'due_date' => Carbon::parse($fee->due_date)->format('M j, Y'),
                    'status' => self::feePaymentStatusLabel($fee),
                    'paid_at' => $fee->paid_at ? Carbon::parse($fee->paid_at)->format('M j, Y g:i A') : null,
                    'recorded_by' => $fee->recorded_by,
                ])->values());
        }
        return view('users.index',['users'=>$users, 'paymentHistory'=>$paymentHistory]);
    }
    public function createUser() {
        abort_unless(request()->user()->hasRole('admin'),403);
        return view('users.create',['rooms'=>$this->roomChoices()]);
    }
    public function storeUser(Request $r) {
        abort_unless($r->user()->hasRole('admin'),403);
        $d=$r->validate(['name'=>'required|max:255','email'=>'required|email|max:255|unique:users,email','password'=>'required|min:8','role'=>['required',Rule::in(['admin','president','homeowner','maintenance','inventory'])],'phone'=>'nullable|max:30','assigned_room'=>'nullable|max:255','room_id'=>'nullable|exists:building_rooms,id']);
        $d=$this->applyAssignedRoom($d);
        $d['email']=strtolower($d['email']);
        $d['password']=Hash::make($d['password']);
        DB::transaction(function()use($d,$r){$user=User::create($d);ModuleAccess::ensureFor($user);$this->saveAccess($r,$user);});
        return redirect()->route('users.index')->with('success','User account created.');
    }
    public function editUser(User $user) {
        abort_unless(request()->user()->hasRole('admin'),403);
        return view('users.edit',['account'=>$user,'rooms'=>$this->roomChoices()]);
    }
    public function updateUser(Request $r,User $user) {
        abort_unless($r->user()->hasRole('admin'),403);
        $d=$r->validate(['name'=>'required|max:255','email'=>['required','email','max:255',Rule::unique('users','email')->ignore($user->id)],'password'=>'nullable|min:8','role'=>['required',Rule::in(['admin','president','homeowner','maintenance','inventory'])],'phone'=>'nullable|max:30','assigned_room'=>'nullable|max:255','room_id'=>'nullable|exists:building_rooms,id']);
        $d=$this->applyAssignedRoom($d);
        $d['email']=strtolower($d['email']);
        if(empty($d['password']))unset($d['password']); else $d['password']=Hash::make($d['password']);
        DB::transaction(function()use($d,$r,$user){$user->update($d);$this->saveAccess($r,$user);});
        return redirect()->route('users.index')->with('success','User account updated.');
    }
    public function toggleHomeownerStatus(Request $r,User $user) {
        if ($r->user()->hasRole('president')) {
            abort_unless($user->hasRole('homeowner'),403,'Presidents can enable or disable homeowner accounts only.');
        } else {
            abort_unless($r->user()->hasRole('admin'),403);
            abort_if($user->is($r->user()),403,'You cannot disable your own account.');
        }
        $user->update(['is_active'=>!$user->is_active]);
        return back()->with('success',"{$user->name}'s account has been ".($user->is_active?'enabled.':'disabled.'));
    }
    public function updateUserAccess(Request $r,User $user) {
        abort(403,'Module access cannot be changed manually.');
    }
    private function saveAccess(Request $r,User $user): void {
        $access=ModuleAccess::ensureFor($user);
        $values=$user->wasChanged('role') ? ModuleAccess::defaultsFor($user->role) : array_intersect_key((array)$access,array_flip(ModuleAccess::keys()));
        DB::table('user_access')->where('user_id',$user->id)->update([...$values,'updated_at'=>now()]);
    }
    private function roomChoices() {
        return DB::table('building_rooms as r')->join('building_floors as f','f.id','=','r.floor_id')->join('residential_buildings as b','b.id','=','f.building_id')
            ->select('r.id','r.room_no','f.floor_number','b.name as building_name')->orderBy('b.name')->orderBy('f.floor_number')->orderBy('r.room_no')->get();
    }
    private function applyAssignedRoom(array $data): array {
        $assignedRoom=trim((string)($data['assigned_room'] ?? ''));
        unset($data['assigned_room']);
        $room=($data['room_id'] ?? null) ? DB::table('building_rooms')->find($data['room_id']) : null;
        if (! $room && $assignedRoom) {
            $room=$this->roomChoices()->first(fn($choice) => $choice->building_name.' · Floor '.$choice->floor_number.' · Room '.$choice->room_no === $assignedRoom);
        }
        if (! $room && strlen($assignedRoom) > 30) {
            throw ValidationException::withMessages(['assigned_room' => 'A custom unit must not exceed 30 characters.']);
        }
        $data['room_id']=$room?->id;
        $data['unit_no']=$room?->room_no ?? ($assignedRoom ?: null);
        return $data;
    }
    private function presidentBuilding(User $user): ?object {
        return DB::table('residential_buildings')->where('president_id',$user->id)->first();
    }
    private function assertPresidentCanManageFee(User $user): void {
        abort_unless($user->hasRole('president'),403);
    }
    private function scopeFeesToPresidentBuilding($query, User $user): ?object {
        $building = $this->presidentBuilding($user);
        if (! $building) {
            $query->whereRaw('1 = 0');
            return null;
        }

        $query->whereExists(function ($buildingQuery) use ($building) {
            $buildingQuery->selectRaw('1')
                ->from('building_rooms as br')
                ->join('building_floors as bf', 'bf.id', '=', 'br.floor_id')
                ->whereColumn('br.id', 'u.room_id')
                ->where('bf.building_id', $building->id);
        });

        return $building;
    }
    private function assertPresidentCanManageFeeRecord(User $user, object $fee): void {
        $this->assertPresidentCanManageFee($user);
        $building = $this->presidentBuilding($user);
        if (! $building) return;

        $belongsToBuilding = DB::table('users as u')
            ->join('building_rooms as br', 'br.id', '=', 'u.room_id')
            ->join('building_floors as bf', 'bf.id', '=', 'br.floor_id')
            ->where('u.id', $fee->user_id)
            ->where('bf.building_id', $building->id)
            ->exists();
        abort_unless($belongsToBuilding, 403);
    }
    public function monthlyFees(Request $r) {
        $q=DB::table('tbl_monthly_fee as f')->join('users as u','u.id','=','f.user_id')->select('f.*','u.name as homeowner','u.unit_no');
        if($r->user()->role==='homeowner')$q->where('f.user_id',$r->user()->id);
        $homeowners=User::query()->from('users as u')->where('u.role','homeowner')->where('u.is_active',1)
            ->whereNotNull('u.unit_no')->where('u.unit_no','<>','')->orderBy('u.name');
        $building = null;
        if ($r->user()->hasRole('president')) {
            $building = $this->scopeFeesToPresidentBuilding($q, $r->user());
            $this->scopeFeesToPresidentBuilding($homeowners, $r->user());
        }
        $fees=$q->orderBy('f.due_date')->orderBy('f.billing_month')->orderBy('f.id')->get();
        $homeownerBalances=$fees->groupBy('user_id')->map(fn ($items) => (float) $items->sum(fn ($fee) => max(0, (float) $fee->amount - (float) $fee->paid_amount)));
        $pendingPayments=collect();
        if ($r->user()->hasRole('president')) {
            $pendingQuery=DB::table('homeowner_fee_payments as p')->join('users as u','u.id','=','p.user_id')
                ->select('p.*','u.name as homeowner','u.unit_no')->where('p.status','pending');
            $this->scopeFeesToPresidentBuilding($pendingQuery, $r->user());
            $pendingPayments=$pendingQuery->orderBy('p.created_at')->get();
        }
        $homeownerBalance=$r->user()->hasRole('homeowner') ? (float) $fees->sum(fn ($fee) => max(0, (float) $fee->amount - (float) $fee->paid_amount)) : 0;
        $homeowners=$homeowners->get();
        $paymentHomeowners=$homeowners->filter(fn ($homeowner) => ($homeownerBalances[$homeowner->id] ?? 0) > 0.00001);
        return view('monthly-fees.index',compact('fees','pendingPayments','homeownerBalance','homeowners','paymentHomeowners','homeownerBalances')+['feeCategories'=>self::FEE_CATEGORIES,'feeBuilding'=>$building]);
    }
    public function feePaymentHistory(Request $r, int $id) {
        $fee=DB::table('tbl_monthly_fee as f')->leftJoin('users as approver','approver.id','=','f.payment_approved_by')
            ->where('f.id',$id)->select('f.*','approver.name as legacy_recorded_by')->first();
        abort_unless($fee,404);
        if ($r->user()->hasRole('homeowner')) abort_unless((int)$fee->user_id === (int)$r->user()->id,403);
        if ($r->user()->hasRole('president')) $this->assertPresidentCanManageFeeRecord($r->user(),$fee);

        $history=DB::table('homeowner_fee_payment_allocations as a')->join('homeowner_fee_payments as p','p.id','=','a.payment_id')
            ->leftJoin('users as submitter','submitter.id','=','p.submitted_by')
            ->leftJoin('users as approver','approver.id','=','p.approved_by')
            ->where('a.fee_id',$fee->id)->orderBy('p.payment_date')->orderBy('p.id')
            ->select('p.id as payment_id','a.amount as allocated_amount','p.payment_method','p.reference','p.payment_date','p.status','p.created_at as submitted_at','p.approved_at','submitter.name as submitted_by_name','approver.name as approved_by_name')->get()
            ->map(fn ($payment) => [
                'source'=>'Payment #'.$payment->payment_id,
                'amount'=>(float)$payment->allocated_amount,
                'method'=>strtoupper($payment->payment_method),
                'reference'=>$payment->reference ?: '—',
                'payment_date'=>Carbon::parse($payment->payment_date)->format('M j, Y'),
                'submitted_by'=>$payment->submitted_by_name ?: '—',
                'approved_by'=>$payment->approved_by_name ?: '—',
                'status'=>str($payment->status)->title()->toString(),
            ])->values();
        if ($history->isEmpty() && (float)$fee->paid_amount > 0) {
            $history->push([
                'source'=>'Legacy fee payment',
                'amount'=>(float)$fee->paid_amount,
                'method'=>strtoupper($fee->payment_method ?: (!empty($fee->gcash_reference) ? 'gcash' : 'cash')),
                'reference'=>$fee->gcash_reference ?: '—',
                'payment_date'=>$fee->paid_at ? Carbon::parse($fee->paid_at)->format('M j, Y') : '—',
                'submitted_by'=>'—',
                'approved_by'=>$fee->legacy_recorded_by ?: '—',
                'status'=>$fee->status === 'paid' ? 'Approved' : str($fee->status)->title()->toString(),
            ]);
        }

        return response()->json([
            'fee'=>self::feeCategoryLabel($fee->category).' · '.Carbon::parse($fee->billing_month)->format('F Y'),
            'paid_amount'=>(float)$fee->paid_amount,
            'history'=>$history,
        ]);
    }
    private function assertPresidentCanManageHomeowner(User $president, int $homeownerId): void {
        $this->assertPresidentCanManageFee($president);
        $building=$this->presidentBuilding($president);
        abort_unless($building, 403, 'Assign the President to a building before recording payments.');
        $belongsToBuilding=DB::table('users as u')->join('building_rooms as br','br.id','=','u.room_id')
            ->join('building_floors as bf','bf.id','=','br.floor_id')->where('u.id',$homeownerId)->where('u.role','homeowner')
            ->where('bf.building_id',$building->id)->exists();
        abort_unless($belongsToBuilding,403);
    }
    private function allocateHomeownerFeePayment(object $payment, int $approvedBy): void {
        $remaining=(float) $payment->amount;
        $fees=DB::table('tbl_monthly_fee')->where('user_id',$payment->user_id)
            ->whereNotIn('status',['paid','waived'])->whereRaw('paid_amount < amount')
            ->orderBy('due_date')->orderBy('billing_month')->orderBy('id')->lockForUpdate()->get();
        foreach ($fees as $fee) {
            if ($remaining <= 0) break;
            $balance=round((float)$fee->amount-(float)$fee->paid_amount,2);
            $applied=min($remaining,$balance);
            $newPaid=round((float)$fee->paid_amount+$applied,2);
            $isPaid=$newPaid+0.00001 >= (float)$fee->amount;
            DB::table('tbl_monthly_fee')->where('id',$fee->id)->update([
                'paid_amount'=>$newPaid,
                'status'=>$isPaid?'paid':'partial',
                'payment_method'=>$payment->payment_method,
                'paid_at'=>$isPaid ? now() : null,
                'payment_approved_by'=>$approvedBy,
                'payment_approved_at'=>now(),
                'updated_at'=>now(),
            ]);
            DB::table('homeowner_fee_payment_allocations')->insert([
                'payment_id'=>$payment->id,
                'fee_id'=>$fee->id,
                'amount'=>$applied,
                'created_at'=>now(),
                'updated_at'=>now(),
            ]);
            $remaining=round($remaining-$applied,2);
        }
        if ($remaining > 0.00001) throw ValidationException::withMessages(['amount'=>'Payment is greater than the outstanding Homeowners Fee balance.']);
    }
    public function storeHomeownerFeePayment(Request $r) {
        $isHomeowner=$r->user()->hasRole('homeowner');
        $data=$r->validate([
            'homeowner_id'=>$isHomeowner ? 'nullable' : 'required|integer|exists:users,id',
            'amount'=>'required|numeric|min:0.01',
            'payment_method'=>['required',Rule::in(['cash','gcash'])],
            'reference'=>'nullable|string|max:64',
            'payment_date'=>'nullable|date',
        ]);
        if ($isHomeowner && $data['payment_method'] !== 'gcash') throw ValidationException::withMessages(['payment_method'=>'Homeowners may submit GCash payments only.']);
        if ($data['payment_method'] === 'gcash' && blank($data['reference'] ?? null)) throw ValidationException::withMessages(['reference'=>'Enter the GCash reference number.']);
        $homeownerId=$isHomeowner ? $r->user()->id : (int)$data['homeowner_id'];
        if (! $isHomeowner) $this->assertPresidentCanManageHomeowner($r->user(),$homeownerId);
        try {
            DB::transaction(function () use ($r,$data,$homeownerId,$isHomeowner) {
                if ($isHomeowner && DB::table('homeowner_fee_payments')->where('user_id',$homeownerId)->where('status','pending')->exists()) {
                    throw ValidationException::withMessages(['amount'=>'A payment is already awaiting President approval.']);
                }
                $outstanding=(float)DB::table('tbl_monthly_fee')->where('user_id',$homeownerId)->whereNotIn('status',['paid','waived'])
                    ->lockForUpdate()->get(['amount','paid_amount'])->sum(fn ($fee) => max(0,(float)$fee->amount-(float)$fee->paid_amount));
                if ((float)$data['amount'] > $outstanding) throw ValidationException::withMessages(['amount'=>'Payment cannot exceed the outstanding balance of ₱'.number_format($outstanding,2).'.']);
                $paymentId=DB::table('homeowner_fee_payments')->insertGetId([
                    'user_id'=>$homeownerId,
                    'amount'=>$data['amount'],
                    'payment_method'=>$data['payment_method'],
                    'reference'=>blank($data['reference'] ?? null) ? null : trim($data['reference']),
                    'payment_date'=>$data['payment_date'] ?? now()->toDateString(),
                    'status'=>$isHomeowner?'pending':'approved',
                    'submitted_by'=>$r->user()->id,
                    'approved_by'=>$isHomeowner?null:$r->user()->id,
                    'approved_at'=>$isHomeowner?null:now(),
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
                if (! $isHomeowner) $this->allocateHomeownerFeePayment(DB::table('homeowner_fee_payments')->find($paymentId),$r->user()->id);
            });
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['reference'=>'This payment reference is already recorded.']);
        }
        return back()->with('success',$isHomeowner?'Payment submitted for President approval.':'Payment recorded and allocated to the oldest fees first.');
    }
    public function approveHomeownerFeePayment(Request $r,int $id) {
        DB::transaction(function () use ($r,$id) {
            $payment=DB::table('homeowner_fee_payments')->where('id',$id)->lockForUpdate()->first();
            abort_unless($payment,404);
            $this->assertPresidentCanManageHomeowner($r->user(),$payment->user_id);
            if ($payment->status !== 'pending') return;
            $this->allocateHomeownerFeePayment($payment,$r->user()->id);
            DB::table('homeowner_fee_payments')->where('id',$id)->update(['status'=>'approved','approved_by'=>$r->user()->id,'approved_at'=>now(),'updated_at'=>now()]);
        });
        return back()->with('success','Payment approved and allocated to the oldest fees first.');
    }
    public function monthlyExpensesReport(Request $r) {
        $this->assertPresidentCanManageFee($r->user());
        $month = $r->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? now()->format('Y-m');
        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $expenses = $this->recentCommunityExpenses($r->user()->id)
            ->filter(fn ($expense) => Carbon::parse($expense->activity_date)->betweenIncluded($start, $end))
            ->sortBy('activity_date')->values();

        return view('monthly-fees.expenses-report', [
            'month' => $month,
            'monthLabel' => $start->format('F Y'),
            'expenses' => $expenses,
            'totalExpenses' => (float) $expenses->sum('cost'),
        ]);
    }
    public function expensesCollectedReport(Request $r) {
        $this->assertCanViewCommunityExpenses($r->user());
        $selectedId = $r->validate(['expense' => 'nullable|integer'])['expense'] ?? null;
        $reportsQuery = DB::table('president_expenses as e')->join('users as u', 'u.id', '=', 'e.created_by')
            ->when($r->user()->hasRole('president'), fn ($query) => $query->where('e.created_by', $r->user()->id))
            ->select('e.*', 'u.name as prepared_by')
            ->addSelect(['photo_id' => $this->latestEvidenceId('expense_collected', 'e.id')])
            ->orderByDesc('e.expense_date')->orderByDesc('e.id');
        $report = $selectedId ? (clone $reportsQuery)->where('e.id', $selectedId)->first() : null;
        abort_if($selectedId && ! $report, 404);
        $reports = $reportsQuery->paginate(5);
        $lines = $report ? DB::table('president_expense_lines')->where('expense_id', $report->id)->orderBy('id')->get() : collect();
        $collectedFunds = $this->collectedCommunityFunds();
        $totalExpenses = $this->totalCommunityExpenses();

        return view('monthly-fees.expenses-collected', [
            'report' => $report,
            'reports' => $reports,
            'lines' => $lines,
            'collectedFunds' => $collectedFunds,
            'totalExpenses' => $totalExpenses,
            'availableFunds' => $collectedFunds - $totalExpenses,
            'canManageExpenses' => $r->user()->hasRole('president'),
        ]);
    }
    public function storeExpensesCollected(Request $r) {
        $this->assertCanRecordCommunityExpenses($r->user());
        $data = $r->validate([
            'purpose' => ['required', Rule::in(['janitorial', 'activity', 'event', 'other'])],
            'other_purpose' => 'nullable|string|max:120',
            'expense_date' => 'required|date',
            'lines' => 'required|array|min:1|max:50',
            'lines.*.description' => 'nullable|string|max:255',
            'lines.*.amount' => 'nullable|numeric|min:0.01',
        ]);
        if ($data['purpose'] === 'other' && blank($data['other_purpose'] ?? null)) {
            throw ValidationException::withMessages(['other_purpose' => 'Enter the other purpose.']);
        }
        $lines = collect($data['lines'])->map(fn ($line) => [
            'description' => trim((string) ($line['description'] ?? '')),
            'amount' => $line['amount'] ?? null,
        ])->filter(fn ($line) => $line['description'] !== '' || $line['amount'] !== null)->values();
        if ($lines->isEmpty() || $lines->contains(fn ($line) => $line['description'] === '' || $line['amount'] === null)) {
            throw ValidationException::withMessages(['lines' => 'Each expense line needs both a description and an amount.']);
        }
        $total = round((float) $lines->sum(fn ($line) => (float) $line['amount']), 2);
        $reportId = DB::transaction(function () use ($r, $data, $lines, $total) {
            $available = $this->collectedCommunityFunds(true) - $this->totalCommunityExpensesLocked();
            if ($total > $available) {
                throw ValidationException::withMessages(['lines' => 'The total expense cannot exceed the available funds of ₱'.number_format(max(0, $available), 2).'.']);
            }
            $id = DB::table('president_expenses')->insertGetId([
                'purpose' => $data['purpose'],
                'other_purpose' => $data['purpose'] === 'other' ? trim($data['other_purpose']) : null,
                'expense_date' => $data['expense_date'],
                'total_amount' => $total,
                'created_by' => $r->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('president_expense_lines')->insert($lines->map(fn ($line) => [
                'expense_id' => $id,
                'description' => $line['description'],
                'amount' => $line['amount'],
                'created_at' => now(),
                'updated_at' => now(),
            ])->all());
            return $id;
        });

        return redirect()->route('monthly-fees.expenses-collected', ['expense' => $reportId])
            ->with('success', 'Expenses Collected report saved and deducted from available funds.');
    }
    public function storeExpensesCollectedPhoto(Request $r, int $id) {
        $this->assertCanRecordCommunityExpenses($r->user());
        $data = $r->validate([
            'photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
        ], ['photo.max' => 'Expense photo must not exceed 5 MB.']);
        $expense = DB::table('president_expenses')
            ->where('id', $id)
            ->when($r->user()->hasRole('president'), fn ($query) => $query->where('created_by', $r->user()->id))
            ->first();
        abort_unless($expense, 404);

        DB::transaction(fn () => $this->storeEvidence($data['photo'], 'expense_collected', $expense->id, $r->user()->id));

        return back()->with('success', 'Expense report photo attached.');
    }
    public function storeMonthlyFee(Request $r) {
        $this->assertPresidentCanManageFee($r->user());
        $d=$r->validate(['category'=>['required',Rule::in([...array_keys(self::FEE_CATEGORIES), 'other'])],'other_category'=>'nullable|string|max:40','billing_month'=>'required|date_format:Y-m','amount'=>'required|numeric|min:0','due_date'=>'required|date','notes'=>'nullable|max:2000']);
        $d['category'] = $this->resolvedFeeCategory($d['category'], $d['other_category'] ?? null);
        unset($d['other_category']);
        $d['billing_month'].='-01';
        [$created,$skipped]=DB::transaction(function()use($d,$r){
            $homeowners=User::query()->from('users as u')->where('u.role','homeowner')->orderBy('u.id');
            $this->scopeFeesToPresidentBuilding($homeowners, $r->user());
            $homeowners=$homeowners->lockForUpdate()->get();
            if($homeowners->isEmpty())throw ValidationException::withMessages(['billing_month'=>'No homeowners are available to bill.']);
            $existing=DB::table('tbl_monthly_fee')->where('billing_month',$d['billing_month'])->where('category',$d['category'])->pluck('user_id')->all();
            $created=0;
            foreach($homeowners as $homeowner){
                if(in_array($homeowner->id,$existing))continue;
                $this->saveNotifiedRecord('tbl_monthly_fee',[...$d,'user_id'=>$homeowner->id,'status'=>'unpaid','recorded_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
                $created++;
            }
            return [$created,$homeowners->count()-$created];
        });
        return back()->with('success',"Billing created for {$created} homeowners. {$skipped} existing entries preserved.");
    }
    public function submitFeePayment(Request $r,int $id) {
        $r->merge(['gcash_reference'=>trim((string)$r->input('gcash_reference'))]);
        $d=$r->validate(['gcash_reference'=>['required','string','max:64','regex:/^[0-9]+$/',Rule::unique('tbl_monthly_fee','gcash_reference')]]);
        try {
            DB::transaction(function()use($r,$id,$d){
                $fee=DB::table('tbl_monthly_fee')->where('id',$id)->lockForUpdate()->first();
                abort_unless($fee,404);
                abort_unless((int)$fee->user_id===(int)$r->user()->id,403);
                if(!in_array($fee->status,['unpaid','overdue']) || $fee->gcash_reference)throw ValidationException::withMessages(['gcash_reference'=>'This fee is already settled or awaiting approval.']);
                DB::table('tbl_monthly_fee')->where('id',$id)->update($d+['payment_submitted_at'=>now(),'updated_at'=>now()]);
            });
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['gcash_reference'=>'This payment reference number has already been submitted.']);
        }
        return back()->with('success','Payment reference submitted. Payment is awaiting President approval.');
    }
    public function approveFeePayment(Request $r,int $id) {
        DB::transaction(function()use($r,$id){
            $fee=DB::table('tbl_monthly_fee')->where('id',$id)->lockForUpdate()->first();
            abort_unless($fee,404);
            $this->assertPresidentCanManageFeeRecord($r->user(), $fee);
            if($fee->payment_approved_at)return;
            if(!$fee->gcash_reference || !in_array($fee->status,['unpaid','overdue']))throw ValidationException::withMessages(['payment'=>'There is no pending payment to approve.']);
            DB::table('tbl_monthly_fee')->where('id',$id)->update(['paid_amount'=>$fee->amount,'status'=>'paid','payment_method'=>'gcash','paid_at'=>now(),'payment_approved_by'=>$r->user()->id,'payment_approved_at'=>now(),'updated_at'=>now()]);
        });
        return back()->with('success','Payment approved as Paid in GCash.');
    }
    public function updateMonthlyFee(Request $r,int $id) {
        $this->assertPresidentCanManageFee($r->user());
        if ($r->input('form_type') === 'monthly_fee_edit') {
            $d=$r->validate([
                'category'=>['required',Rule::in([...array_keys(self::FEE_CATEGORIES), 'other'])],
                'other_category'=>'nullable|string|max:40',
                'billing_month'=>'required|date_format:Y-m',
                'amount'=>'required|numeric|min:0',
                'due_date'=>'required|date',
                'notes'=>'nullable|string|max:2000',
            ]);
            $d['category'] = $this->resolvedFeeCategory($d['category'], $d['other_category'] ?? null);
            unset($d['other_category']);
            $d['billing_month'].='-01';
            DB::transaction(function()use($id,$d){
                $fee=DB::table('tbl_monthly_fee')->where('id',$id)->lockForUpdate()->first();
                abort_unless($fee,404);
                $this->assertPresidentCanManageFeeRecord($r->user(), $fee);
                if((float) $fee->paid_amount > 0 || DB::table('homeowner_fee_payment_allocations')->where('fee_id',$fee->id)->exists())throw ValidationException::withMessages(['fee'=>'A fee with payment allocations cannot be edited.']);
                $duplicate=DB::table('tbl_monthly_fee')->where('user_id',$fee->user_id)->where('billing_month',$d['billing_month'])->where('category',$d['category'])->where('id','<>',$id)->exists();
                if($duplicate)throw ValidationException::withMessages(['billing_month'=>'This homeowner already has this fee category for the selected month.']);
                DB::table('tbl_monthly_fee')->where('id',$id)->update([...$d,'updated_at'=>now()]);
            });
            return back()->with('success','Homeowners Fee updated.');
        }

        $d=$r->validate(['payment_method'=>['required',Rule::in(['cash','gcash'])]]);
        DB::transaction(function()use($r,$id,$d){
            $fee=DB::table('tbl_monthly_fee')->where('id',$id)->lockForUpdate()->first();
            abort_unless($fee,404);
            $this->assertPresidentCanManageFeeRecord($r->user(), $fee);
            $this->updateNotifiedRecord('tbl_monthly_fee',$id,['paid_amount'=>$fee->amount,'status'=>'paid','payment_method'=>$d['payment_method'],'paid_at'=>now(),'payment_approved_by'=>$r->user()->id,'payment_approved_at'=>now(),'updated_at'=>now()]);
        });
        return back()->with('success','Payment recorded as '.($d['payment_method'] === 'cash' ? 'Paid in Cash.' : 'Paid in GCash.'));
    }
    private function resolvedFeeCategory(string $category, ?string $otherCategory): string {
        if ($category !== 'other') return $category;
        $otherCategory = trim((string) $otherCategory);
        if ($otherCategory === '') throw ValidationException::withMessages(['other_category' => 'Enter the other fee category.']);
        return $otherCategory;
    }
}
