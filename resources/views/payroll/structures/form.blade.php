@extends('layouts.app')
@section('title', $structure->exists ? 'Edit '.$structure->name : 'New Salary Structure')

@section('content')
@php
    $items = old('items', $structure->items->map(fn ($i) => $i->only(['salary_component_id', 'calc_type', 'amount', 'formula', 'min_amount', 'max_amount']))->all());
    if (! $items) $items = [['salary_component_id' => '', 'calc_type' => 'percent_of_gross', 'amount' => 50]];
@endphp
<form method="POST" action="{{ $structure->exists ? route('salary-structures.update', $structure) : route('salary-structures.store') }}">
    @csrf @if ($structure->exists) @method('PUT') @endif
    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center py-3">
            <h1 class="page-title fs-5">{{ $structure->exists ? 'Edit Salary Structure' : 'New Salary Structure' }}</h1>
            <a href="{{ route('salary-structures.index') }}" class="btn btn-light btn-sm">Back</a>
        </div>
        <div class="card-body row g-3">
            <x-field name="code" label="Code" :value="$structure->code" required col="3"/>
            <x-field name="name" label="Name" :value="$structure->name" required col="5"/>
            <x-field name="is_active" label="Active" type="checkbox" :value="$structure->is_active" col="2"/>
            <x-field name="description" label="Description" :value="$structure->description" col="12"/>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center">Components (calculated top to bottom)
            <button type="button" class="btn btn-sm btn-outline-primary" id="addRow"><i class="bi bi-plus"></i> Add component</button></div>
        <div class="table-responsive"><table class="table align-middle mb-0" id="itemsTable">
            <thead><tr><th style="width:24%">Component</th><th style="width:18%">Calculation</th><th>Amount / % / Formula</th><th style="width:11%">Min</th><th style="width:11%">Max</th><th></th></tr></thead>
            <tbody>
            @foreach ($items as $i => $row)
                <tr>
                    <td><select name="items[{{ $i }}][salary_component_id]" class="form-select form-select-sm" required>
                        <option value="">--</option>
                        @foreach ($components as $c)<option value="{{ $c->id }}" data-code="{{ $c->code }}" @selected($row['salary_component_id'] == $c->id)>{{ $c->code }} - {{ $c->name }} ({{ $c->type }})</option>@endforeach
                    </select></td>
                    <td><select name="items[{{ $i }}][calc_type]" class="form-select form-select-sm calc">
                        @foreach (\App\Models\SalaryStructureItem::CALC_TYPES as $k => $l)<option value="{{ $k }}" @selected(($row['calc_type'] ?? '') === $k)>{{ $l }}</option>@endforeach
                    </select></td>
                    <td>
                        <input type="number" step="0.01" name="items[{{ $i }}][amount]" value="{{ $row['amount'] ?? '' }}" class="form-control form-control-sm amt" placeholder="Amount or %">
                        <input type="text" name="items[{{ $i }}][formula]" value="{{ $row['formula'] ?? '' }}" class="form-control form-control-sm font-monospace frm" placeholder="e.g. BASIC * 40 / 100">
                    </td>
                    <td><input type="number" step="0.01" name="items[{{ $i }}][min_amount]" value="{{ $row['min_amount'] ?? '' }}" class="form-control form-control-sm"></td>
                    <td><input type="number" step="0.01" name="items[{{ $i }}][max_amount]" value="{{ $row['max_amount'] ?? '' }}" class="form-control form-control-sm"></td>
                    <td><button type="button" class="btn btn-sm btn-link text-danger del"><i class="bi bi-x-lg"></i></button></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <div class="card-footer bg-white small text-muted">
            Formula variables: <code>GROSS</code>, <code>CTC</code>, <code>MONTH_DAYS</code>, <code>PAID_DAYS</code> and the code of any component above the row.
            Functions: <code>MIN()</code> <code>MAX()</code> <code>ROUND(x, d)</code> <code>FLOOR()</code> <code>CEIL()</code>.
            PF, ESI and PT are added automatically from Statutory Rules - do not add them here.
        </div>
    </div>

    @if ($structure->exists)
    <div class="card mb-3"><div class="card-body d-flex gap-2 align-items-center">
        <span class="small">Preview for monthly gross ₹</span>
        <input type="number" id="pvGross" value="33000" class="form-control form-control-sm" style="width:140px">
        <button type="button" class="btn btn-sm btn-outline-secondary" id="pvBtn">Preview (saved version)</button>
        <div id="pvOut" class="small ms-3"></div>
    </div></div>
    @endif

    <div class="text-end"><button class="btn btn-primary"><i class="bi bi-check2"></i> Save Structure</button></div>
</form>
@endsection

@push('scripts')
<script>
const tbody = document.querySelector('#itemsTable tbody');
function toggle(tr) {
    const t = tr.querySelector('.calc').value;
    tr.querySelector('.amt').style.display = ['fixed', 'percent_of_gross'].includes(t) ? '' : 'none';
    tr.querySelector('.frm').style.display = t === 'formula' ? '' : 'none';
}
function renumber() {
    [...tbody.rows].forEach((tr, i) => tr.querySelectorAll('[name]').forEach(el => el.name = el.name.replace(/items\[\d+]/, `items[${i}]`)));
}
tbody.addEventListener('change', e => e.target.classList.contains('calc') && toggle(e.target.closest('tr')));
tbody.addEventListener('click', e => { if (e.target.closest('.del') && tbody.rows.length > 1) { e.target.closest('tr').remove(); renumber(); } });
document.getElementById('addRow').onclick = () => {
    const tr = tbody.rows[0].cloneNode(true);
    tr.querySelectorAll('input').forEach(i => i.value = '');
    tr.querySelectorAll('select').forEach(s => s.selectedIndex = 0);
    tbody.appendChild(tr); renumber(); toggle(tr);
};
[...tbody.rows].forEach(toggle);

document.getElementById('pvBtn')?.addEventListener('click', async () => {
    const r = await fetch(`{{ $structure->exists ? route('salary-structures.preview', $structure) : '' }}?gross=${document.getElementById('pvGross').value}`, { headers: { Accept: 'application/json' } });
    const d = await r.json();
    document.getElementById('pvOut').innerHTML = d.rows.map(x => `${x.code}: <b>₹${x.monthly.toLocaleString('en-IN')}</b>`).join(' · ') +
        (Math.abs(d.difference) > 0.01 ? ` <span class="text-danger">(difference ₹${d.difference})</span>` : ' <span class="text-success">✓ balances</span>');
});
</script>
@endpush
