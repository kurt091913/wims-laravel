@extends('layouts.app')
@section('title','Stock Transaction')
@section('content')
@php
    $stockRows=old('items',[
        ['item_id'=>null,'quantity'=>1],
    ]);
    $stockItemOptions=$stockItems->map(fn($item)=>[
        'id'=>(string)$item->id,
        'label'=>$item->name.' ('.$item->sku.')',
        'on_hand'=>(float)$item->quantity,
        'unit'=>$item->unit,
    ])->values();
@endphp

<div class="card shadow-sm">
    <div class="card-header bg-white border-0 px-4 pt-3 pb-0 d-flex justify-content-end gap-2">
        <a class="btn btn-light border" href="{{ route('inventory.index') }}"><x-button-icon name="close" />Back</a>
        <button class="btn btn-success" type="submit" form="stockTransactionForm"><x-button-icon name="save" />Save transaction</button>
    </div>
    <form method="post" action="{{ route('inventory.stock') }}" id="stockTransactionForm">@csrf<input type="hidden" name="form_type" value="stock_transaction"><input type="hidden" name="request_token" value="{{ $stockSubmissionToken }}">
        <div class="card-body px-4"><div class="row g-3">
            <div class="col-md-6"><label class="form-label" for="transaction_type">Transaction type</label><select class="form-select" id="transaction_type" name="transaction_type" required>@foreach(['receive'=>'Stock In','issue'=>'Stock Out'] as $type=>$label)<option value="{{ $type }}" @selected(old('transaction_type','receive')===$type)>{{ $label }}</option>@endforeach</select></div>
            <div class="col-md-6" data-stock-in-field><label class="form-label" for="stocked_at">Transaction Date</label><input class="form-control" type="datetime-local" id="stocked_at" name="stocked_at" value="{{ old('stocked_at',now()->format('Y-m-d\\TH:i')) }}"><div class="form-text">Required for every Stock In entry.</div></div>
            <div class="col-md-6" data-requester-field><label class="form-label" for="requester_name">Requester name</label><input class="form-control" id="requester_name" name="requester_name" value="{{ old('requester_name') }}"></div>
            <div class="col-md-6" data-requester-field><label class="form-label" for="requester_department">Department</label><input class="form-control" id="requester_department" name="requester_department" value="{{ old('requester_department') }}"></div>
            <div class="col-12"><label class="form-label" for="remarks">Remarks</label><textarea class="form-control" id="remarks" name="remarks" rows="3">{{ old('remarks') }}</textarea></div>
            <div class="col-12"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2"><div><label class="form-label mb-0">Item list</label><div class="form-text">Type one or more characters to search and select an item.</div></div><button type="button" class="btn btn-outline-success btn-sm" id="addStockRow"><x-button-icon name="plus" />Add row</button></div><div class="table-responsive border rounded"><table class="table table-sm align-middle mb-0"><thead class="table-light"><tr><th scope="col" class="text-center" style="width:4rem">#</th><th scope="col">Item Description</th><th scope="col">Onhand</th><th scope="col" style="width:9rem">Qty</th><th scope="col" class="text-center" style="width:5rem">Action</th></tr></thead><tbody id="stockTransactionRows"></tbody></table></div><template id="stockTransactionRowTemplate"><tr data-stock-row><td class="text-center text-muted" data-row-number></td><td><input class="form-control stock-item-search" placeholder="Search item description" autocomplete="off" role="combobox" aria-autocomplete="list" aria-controls="stockItemSearchResults" aria-expanded="false" required><input type="hidden" class="stock-item-id"></td><td class="text-nowrap" data-on-hand>—</td><td><input class="form-control stock-quantity" type="number" step=".01" min=".01" value="1" required></td><td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger stock-row-delete" title="Delete row" aria-label="Delete row"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2M19 6L18 20H6L5 6M10 11v5M14 11v5"/></svg></button></td></tr></template></div>
        </div></div>
    </form>
</div>
<div id="stockItemSearchResults" class="list-group shadow d-none" role="listbox" style="position:fixed;z-index:1080;max-height:18rem;overflow-y:auto"></div>

<script>
document.addEventListener('DOMContentLoaded',()=>{
    const stockItems=@json($stockItemOptions);
    const stockItemsById=new Map(stockItems.map(item=>[item.id,item]));
    const stockItemsByLabel=new Map(stockItems.map(item=>[item.label.toLocaleLowerCase(),item]));
    const stockRows=document.getElementById('stockTransactionRows'), stockRowTemplate=document.getElementById('stockTransactionRowTemplate'), stockSearchResults=document.getElementById('stockItemSearchResults');
    let activeStockSearchRow=null;
    const syncStockRowItem=row=>{const input=row.querySelector('.stock-item-search'), hidden=row.querySelector('.stock-item-id'), onHand=row.querySelector('[data-on-hand]'), item=stockItemsByLabel.get(input.value.trim().toLocaleLowerCase());hidden.value=item?.id||'';input.setCustomValidity(input.value&&!item?'Select an item from the list.':'');onHand.textContent=item?`${Number(item.on_hand).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})} ${item.unit}`:'—';};
    const hideStockItemResults=()=>{if(activeStockSearchRow)activeStockSearchRow.querySelector('.stock-item-search').setAttribute('aria-expanded','false');stockSearchResults.classList.add('d-none');stockSearchResults.replaceChildren();activeStockSearchRow=null;};
    const positionStockItemResults=()=>{if(!activeStockSearchRow)return;const rect=activeStockSearchRow.querySelector('.stock-item-search').getBoundingClientRect(),width=Math.min(rect.width,window.innerWidth-16);stockSearchResults.style.width=`${width}px`;stockSearchResults.style.left=`${Math.max(8,Math.min(rect.left,window.innerWidth-width-8))}px`;stockSearchResults.style.top=`${rect.bottom+4}px`;};
    const showStockItemResults=row=>{const input=row.querySelector('.stock-item-search'),query=input.value.trim().toLocaleLowerCase();syncStockRowItem(row);if(query.length<1||stockItemsByLabel.has(query)){hideStockItemResults();return;}const matches=stockItems.filter(item=>item.label.toLocaleLowerCase().includes(query)).slice(0,8);if(!matches.length){hideStockItemResults();return;}activeStockSearchRow=row;stockSearchResults.replaceChildren();matches.forEach(item=>{const option=document.createElement('button');option.type='button';option.className='list-group-item list-group-item-action text-start';option.setAttribute('role','option');option.textContent=item.label;option.addEventListener('pointerdown',event=>{event.preventDefault();input.value=item.label;syncStockRowItem(row);hideStockItemResults();input.focus();});stockSearchResults.appendChild(option);});positionStockItemResults();stockSearchResults.classList.remove('d-none');input.setAttribute('aria-expanded','true');};
    const numberStockRows=()=>stockRows.querySelectorAll('[data-stock-row]').forEach((row,index)=>{row.querySelector('[data-row-number]').textContent=index+1;row.querySelector('.stock-item-id').name=`items[${index}][item_id]`;row.querySelector('.stock-quantity').name=`items[${index}][quantity]`;row.querySelector('.stock-item-search').setAttribute('aria-label',`Item description ${index+1}`);row.querySelector('.stock-quantity').setAttribute('aria-label',`Quantity ${index+1}`);});
    const addStockRow=(values={})=>{const row=stockRowTemplate.content.firstElementChild.cloneNode(true), item=stockItemsById.get(String(values.item_id||'')), input=row.querySelector('.stock-item-search'), quantity=row.querySelector('.stock-quantity');input.value=item?.label||'';quantity.value=values.quantity||1;input.addEventListener('input',()=>showStockItemResults(row));input.addEventListener('focus',()=>showStockItemResults(row));input.addEventListener('keydown',event=>{if(event.key==='Escape')hideStockItemResults();});row.querySelector('.stock-row-delete').addEventListener('click',()=>{if(activeStockSearchRow===row)hideStockItemResults();row.remove();numberStockRows();});stockRows.appendChild(row);syncStockRowItem(row);numberStockRows();};
    const initialStockRows=@json($stockRows);
    initialStockRows.forEach(row=>addStockRow(row));
    document.getElementById('addStockRow').addEventListener('click',()=>addStockRow());
    document.addEventListener('pointerdown',event=>{if(!stockSearchResults.contains(event.target)&&!event.target.closest('.stock-item-search'))hideStockItemResults();});
    window.addEventListener('resize',positionStockItemResults);window.addEventListener('scroll',positionStockItemResults,true);
    document.getElementById('stockTransactionForm').addEventListener('submit',event=>{const form=event.currentTarget,button=document.querySelector('button[form="stockTransactionForm"]');if(!stockRows.querySelector('[data-stock-row]')){event.preventDefault();addStockRow();return;}if(form.dataset.submitting==='true'){event.preventDefault();return;}form.dataset.submitting='true';if(button){button.disabled=true;button.textContent='Saving…';}});
    const transactionType=document.getElementById('transaction_type');
    const syncTransactionFields=()=>{const type=transactionType.value;document.querySelectorAll('[data-stock-in-field]').forEach(field=>{const visible=type==='receive';field.classList.toggle('d-none',!visible);field.querySelector('input').disabled=!visible;field.querySelector('input').required=visible;});document.querySelectorAll('[data-requester-field]').forEach(field=>{const visible=type==='issue';field.classList.toggle('d-none',!visible);field.querySelector('input').disabled=!visible;field.querySelector('input').required=visible;});};
    transactionType.addEventListener('change',syncTransactionFields);syncTransactionFields();
});
</script>
@endsection
