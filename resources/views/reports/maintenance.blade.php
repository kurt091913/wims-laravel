@extends('layouts.app')
@section('title','Maintenance Reports')
@section('content')
<div class="d-flex flex-wrap gap-2 mb-4">
    <a class="btn btn-outline-primary" href="{{ route('reports.index',['report'=>'inventory']) }}"><x-button-icon name="inventory" />Inventory Report</a>
    <a class="btn btn-success" href="{{ route('reports.index',['report'=>'maintenance']) }}"><x-button-icon name="job_order" />Maintenance Report</a>
</div>
<div class="row g-4 mb-4">
    <div class="col-xl-5"><div class="card shadow-sm h-100 inventory-chart-card"><div class="card-body">
        <div class="d-flex justify-content-between align-items-start mb-3"><div><h2 class="h6 mb-1">Job orders by status</h2><p class="small text-muted mb-0">Maintenance work recorded for the selected period</p></div><span class="badge badge-soft">{{ $periodLabel }}</span></div>
        <canvas id="maintenanceStatusChart" role="img" aria-label="Pie chart of job orders by status"></canvas><div id="maintenanceStatusLegend" class="chart-legend mt-3"></div>
    </div></div></div>
    <div class="col-xl-7"><div class="card shadow-sm h-100 inventory-chart-card"><div class="card-body">
        <div class="d-flex justify-content-between align-items-start mb-3"><div><h2 class="h6 mb-1">Created versus completed</h2><p class="small text-muted mb-0">Maintenance activity over {{ strtolower($periodLabel) }} reporting dates</p></div><div class="small d-flex gap-3"><span><i class="chart-key on-hand"></i>Created</span><span><i class="chart-key reorder"></i>Completed</span></div></div>
        <canvas id="maintenanceTrendChart" role="img" aria-label="Bar chart of created and completed job orders"></canvas>
    </div></div></div>
</div>

<div class="card shadow-sm" id="maintenance-report-list">
    <div class="card-header bg-white border-0 pt-4 px-4"><div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div><h2 class="h5 mb-1">Maintenance {{ $periodLabel }} Report</h2><p class="small text-muted mb-0">{{ $reportRange }} · {{ number_format($summary['jobs']) }} job orders</p></div>
        <form method="get" action="{{ route('reports.index') }}" class="row g-2 align-items-center inventory-filter"><input type="hidden" name="report" value="maintenance">
            <div class="col-sm-auto"><label class="visually-hidden" for="reportPeriod">Report period</label><select class="form-select" id="reportPeriod" name="period"><option value="daily" @selected($period==='daily')>Daily</option><option value="weekly" @selected($period==='weekly')>Weekly</option><option value="monthly" @selected($period==='monthly')>Monthly</option></select></div>
            <div class="col-sm-auto"><label class="visually-hidden" for="reportDate">Report date</label><input class="form-control" id="reportDate" type="{{ $period==='monthly' ? 'month' : 'date' }}" name="report_date" value="{{ $reportInput }}"></div>
            <div class="col-sm-auto d-flex flex-wrap gap-2"><button class="btn btn-success" type="submit"><x-button-icon name="search" />View report</button><a class="btn btn-outline-success" href="{{ route('reports.export',['format'=>'excel','report'=>'maintenance','period'=>$period,'report_date'=>$reportInput]) }}"><x-button-icon name="save" />Export Excel</a><a class="btn btn-success" href="{{ route('reports.export',['format'=>'pdf','report'=>'maintenance','period'=>$period,'report_date'=>$reportInput]) }}"><x-button-icon name="print" />Export PDF</a></div>
        </form>
    </div></div>
    <div class="card-body border-top py-3 px-4"><div class="row g-3 small">
        <div class="col-sm-6 col-xl-4"><div class="text-muted text-uppercase">Job orders</div><div class="fs-5 fw-semibold">{{ number_format($summary['jobs']) }}</div></div>
        <div class="col-sm-6 col-xl-4"><div class="text-muted text-uppercase">Completed</div><div class="fs-5 fw-semibold text-success">{{ number_format($summary['completed']) }}</div></div>
        <div class="col-sm-6 col-xl-4"><div class="text-muted text-uppercase">In progress</div><div class="fs-5 fw-semibold text-primary">{{ number_format($summary['in_progress']) }}</div></div>
    </div></div>
    <div class="table-responsive mt-3"><table data-table-tools class="table table-hover inventory-table align-middle mb-0">
        <thead><tr><th>Created</th><th>Job Order</th><th>Issue</th><th>Unit #</th><th>Technician</th><th>Scheduled</th><th>Status</th><th>Completed</th></tr></thead>
        <tbody>@forelse($jobs as $job)<tr>
            <td>{{ \Illuminate\Support\Carbon::parse($job->created_at)->format('M j, Y g:i A') }}</td><td><span class="font-monospace small">{{ $job->job_no }}</span></td><td class="fw-semibold">{{ $job->title }}</td><td>{{ $job->location ?: '—' }}</td><td>{{ $job->technician ?: 'Unassigned' }}</td><td>{{ $job->scheduled_date ?: '—' }}</td><td><span class="badge rounded-pill {{ in_array($job->status,['completed','verified']) ? 'text-bg-success' : 'text-bg-primary' }}">{{ str($job->status)->replace('_',' ')->title() }}</span></td><td>{{ $job->completed_at ? \Illuminate\Support\Carbon::parse($job->completed_at)->format('M j, Y g:i A') : '—' }}</td>
        </tr>@empty<tr><td colspan="8" class="text-center py-5"><div class="text-muted">No maintenance job orders recorded for this period.</div></td></tr>@endforelse</tbody>
    </table></div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const statuses=@json($statusSummary), trend=@json($trend), colors=['#16a34a','#0d9488','#2563eb','#7c3aed','#ea580c','#ca8a04','#db2777','#64748b'];
    const escapeHtml=value=>{const div=document.createElement('div');div.textContent=value??'';return div.innerHTML;};
    const setupCanvas=(canvas,height=245)=>{const ratio=window.devicePixelRatio||1,width=canvas.parentElement.clientWidth;canvas.width=width*ratio;canvas.height=height*ratio;canvas.style.width=width+'px';canvas.style.height=height+'px';const ctx=canvas.getContext('2d');ctx.scale(ratio,ratio);return {ctx,width,height};};
    const drawCharts=()=>{
        const pie=setupCanvas(document.getElementById('maintenanceStatusChart')),values=statuses.map(row=>Number(row.count)),total=values.reduce((sum,value)=>sum+value,0);let angle=-Math.PI/2;const radius=Math.min(pie.width,pie.height)*.37,cx=pie.width/2,cy=pie.height/2;
        pie.ctx.clearRect(0,0,pie.width,pie.height);if(total>0)statuses.forEach((row,index)=>{const slice=values[index]/total*Math.PI*2;pie.ctx.beginPath();pie.ctx.moveTo(cx,cy);pie.ctx.arc(cx,cy,radius,angle,angle+slice);pie.ctx.closePath();pie.ctx.fillStyle=colors[index%colors.length];pie.ctx.fill();angle+=slice;});else{pie.ctx.beginPath();pie.ctx.arc(cx,cy,radius,0,Math.PI*2);pie.ctx.fillStyle='#e5e7eb';pie.ctx.fill();}
        pie.ctx.beginPath();pie.ctx.arc(cx,cy,radius*.57,0,Math.PI*2);pie.ctx.fillStyle='#fff';pie.ctx.fill();pie.ctx.fillStyle='#14532d';pie.ctx.textAlign='center';pie.ctx.font='700 22px system-ui';pie.ctx.fillText(total.toLocaleString(),cx,cy);pie.ctx.fillStyle='#6b7280';pie.ctx.font='12px system-ui';pie.ctx.fillText('JOB ORDERS',cx,cy+20);
        document.getElementById('maintenanceStatusLegend').innerHTML=statuses.map((row,index)=>`<span><i style="background:${colors[index%colors.length]}"></i>${escapeHtml(row.status)} <b>${Number(row.count).toLocaleString()}</b></span>`).join('')||'<span class="text-muted">No job order data</span>';
        const bar=setupCanvas(document.getElementById('maintenanceTrendChart')),pad={left:48,right:15,top:12,bottom:55},chartW=bar.width-pad.left-pad.right,chartH=bar.height-pad.top-pad.bottom,max=Math.max(1,...trend.flatMap(row=>[Number(row.created),Number(row.completed)]));bar.ctx.clearRect(0,0,bar.width,bar.height);bar.ctx.strokeStyle='#e5e7eb';bar.ctx.fillStyle='#6b7280';bar.ctx.font='11px system-ui';bar.ctx.textAlign='right';
        for(let i=0;i<=4;i++){const y=pad.top+chartH-chartH*i/4;bar.ctx.beginPath();bar.ctx.moveTo(pad.left,y);bar.ctx.lineTo(bar.width-pad.right,y);bar.ctx.stroke();bar.ctx.fillText(Math.round(max*i/4).toLocaleString(),pad.left-7,y+4);}const groupW=trend.length?chartW/trend.length:chartW,bw=Math.min(22,groupW*.28);
        trend.forEach((row,index)=>{const x=pad.left+index*groupW+groupW/2;[[Number(row.created),'#16a34a',-bw-2],[Number(row.completed),'#2563eb',2]].forEach(([value,color,offset])=>{const h=value/max*chartH;bar.ctx.fillStyle=color;bar.ctx.fillRect(x+offset,pad.top+chartH-h,bw,h);});bar.ctx.save();bar.ctx.translate(x,pad.top+chartH+12);bar.ctx.rotate(-.35);bar.ctx.textAlign='right';bar.ctx.fillStyle='#4b5563';bar.ctx.fillText(row.date.slice(5),0,0);bar.ctx.restore();});
    };
    drawCharts();let resizeTimer;window.addEventListener('resize',()=>{clearTimeout(resizeTimer);resizeTimer=setTimeout(drawCharts,150);});
    document.getElementById('reportPeriod').addEventListener('change',event=>{const input=document.getElementById('reportDate');if(event.target.value==='monthly'){input.type='month';input.value=input.value.slice(0,7);}else{input.type='date';if(input.value.length===7)input.value+='-01';}});
});
</script>
@endsection
