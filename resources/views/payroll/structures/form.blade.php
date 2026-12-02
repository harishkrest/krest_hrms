@extends('layouts.app')
@section('title', $structure->exists ? 'Edit '.$structure->name : 'New Salary Structure')

@section('content')
@php
    $items = old('items', $structure->items->map(fn ($i) => $i->only(['salary_component_id', 'calc_type', 'amount', 'formula', 'condition', 'rounding', 'min_amount', 'max_amount']))->all());
    if (! $items) $items = [['salary_component_id' => '', 'calc_type' => 'percent_of_gross', 'amount' => 50]];
@endphp
<form method="POST" action="{{ $structure->exists ? route('salary-structures.update', $structure) : route('salary-structures.store') }}" class="entry-screen">
    @csrf @if ($structure->exists) @method('PUT') @endif
    <div class="entry-head"><h1><i class="bi bi-diagram-3"></i> {{ $structure->exists ? 'Salary Structure · '.$structure->name : 'New Salary Structure' }}</h1>
        <div class="cres-toolbar"><a href="{{ route('salary-structures.index') }}" class="btn btn-light btn-sm">Close</a><button class="btn btn-brass btn-sm"><i class="bi bi-save"></i> Save</button></div></div>
    <div class="entry-body">
        <fieldset class="cres-group"><legend>Header</legend><div class="row g-2">
            <x-field name="code" label="Code" :value="$structure->code" required col="2"/>
            <x-field name="name" label="Name" :value="$structure->name" required col="4"/>
            <x-field name="description" label="Description" :value="$structure->description" col="4"/>
            <x-field name="is_active" label="Active" type="checkbox" :value="$structure->is_active" col="2"/>
        </div></fieldset>

        <fieldset class="cres-group"><legend>Components (calculated top to bottom)</legend>
            <div class="table-responsive"><table class="table table-sm align-middle mb-1" id="itemsTable">
                <thead><tr><th style="width:21%">Component</th><th style="width:17%">Calculation</th><th>Amount / % / Formula / Statutory base</th><th style="width:18%">Condition (optional)</th>
                    <th style="width:9%">Rounding</th><th style="width:7%">Min</th><th style="width:7%">Max</th><th></th></tr></thead>
                <tbody>
                @foreach ($items as $i => $row)
                    <tr>
                        <td><select name="items[{{ $i }}][salary_component_id]" class="form-select form-select-sm comp" required>
                            <option value="">--</option>
                            @foreach ($components as $c)<option value="{{ $c->id }}" data-stat="{{ $c->statutory_type }}" @selected($row['salary_component_id'] == $c->id)>{{ $c->code }} – {{ $c->name }} ({{ $c->type }})</option>@endforeach
                        </select></td>
                        <td><select name="items[{{ $i }}][calc_type]" class="form-select form-select-sm calc">
                            @foreach (\App\Models\SalaryStructureItem::CALC_TYPES as $k => $l)<option value="{{ $k }}" @selected(($row['calc_type'] ?? '') === $k)>{{ $l }}</option>@endforeach
                        </select></td>
                        <td>
                            <input type="number" step="0.01" name="items[{{ $i }}][amount]" value="{{ $row['amount'] ?? '' }}" class="form-control form-control-sm amt" placeholder="Amount or %">
                            <input type="text" name="items[{{ $i }}][formula]" value="{{ $row['formula'] ?? '' }}" class="form-control form-control-sm font-monospace frm" placeholder="BASIC * 40 / 100">
                        </td>
                        <td><input type="text" name="items[{{ $i }}][condition]" value="{{ $row['condition'] ?? '' }}" class="form-control form-control-sm font-monospace" placeholder="GROSS <= 21000"></td>
                        <td><select name="items[{{ $i }}][rounding]" class="form-select form-select-sm"><option value="">Default</option>
                            @foreach (\App\Models\SalaryComponent::ROUNDING as $k => $l)<option value="{{ $k }}" @selected(($row['rounding'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></td>
                        <td><input type="number" step="0.01" name="items[{{ $i }}][min_amount]" value="{{ $row['min_amount'] ?? '' }}" class="form-control form-control-sm"></td>
                        <td><input type="number" step="0.01" name="items[{{ $i }}][max_amount]" value="{{ $row['max_amount'] ?? '' }}" class="form-control form-control-sm"></td>
                        <td class="text-nowrap"><button type="button" class="btn btn-sm btn-link up p-0"><i class="bi bi-arrow-up"></i></button>
                            <button type="button" class="btn btn-sm btn-link text-danger del p-0"><i class="bi bi-x-lg"></i></button></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            <button type="button" class="btn btn-sm btn-outline-primary" id="addRow"><i class="bi bi-plus"></i> Add component</button>
            <div class="small text-muted mt-2">
                Variables: <code>{!! implode('</code> <code>', $vars) !!}</code>, any component code above the row (full month) and <code>CODE_EARNED</code> (after pro-rata).
                Operators <code>+ - * / &lt; &lt;= &gt; &gt;= = != AND OR NOT</code>; functions <code>MIN MAX ROUND FLOOR CEIL ABS IF(cond, a, b)</code>.
                <b>Statutory</b> rows (EPF, ESIC, PT, LWF, TDS, Bonus) use the statutory rules; an optional formula overrides the wage base, e.g. EPF on <code>MIN(BASIC + DA, 15000)</code>.
            </div>
        </fieldset>

        @if ($structure->exists)
        <fieldset class="cres-group"><legend>Preview (saved version)</legend>
            <div class="d-flex gap-2 align-items-center flex-wrap">
                <span class="small">Monthly gross ₹</span><input type="number" id="pvGross" value="33000" class="form-control form-control-sm" style="width:130px">
                <button type="button" class="btn btn-sm btn-outline-secondary" id="pvBtn">Calculate</button>
            </div>
            <div id="pvOut" class="small mt-2"></div>
        </fieldset>
        @endif
    </div>
    <div class="entry-foot"><button class="btn btn-brass"><i class="bi bi-save"></i> Save Structure</button></div>
</form>
@endsection

@push('scripts')
<script>
const tbody = document.querySelector('#itemsTable tbody');
function toggle(tr) {
    const t = tr.querySelector('.calc').value;
    tr.querySelector('.amt').style.display = ['fixed', 'percent_of_gross'].includes(t) ? '' : 'none';
    tr.querySelector('.frm').style.display = ['formula', 'statutory'].includes(t) ? '' : 'none';
    tr.querySelector('.frm').placeholder = t === 'statutory' ? 'Optional wage base, e.g. MIN(BASIC + DA, 15000)' : 'BASIC * 40 / 100';
}
function renumber() { [...tbody.rows].forEach((tr, i) => tr.querySelectorAll('[name]').forEach(el => el.name = el.name.replace(/items\[\d+]/, `items[${i}]`))); }
tbody.addEventListener('change', e => {
    const tr = e.target.closest('tr');
    if (e.target.classList.contains('comp')) {
        const stat = e.target.selectedOptions[0]?.dataset.stat;
        if (stat) tr.querySelector('.calc').value = 'statutory';
    }
    toggle(tr);
});
tbody.addEventListener('click', e => {
    const tr = e.target.closest('tr');
    if (e.target.closest('.del') && tbody.rows.length > 1) { tr.remove(); renumber(); }
    if (e.target.closest('.up') && tr.previousElementSibling) { tbody.insertBefore(tr, tr.previousElementSibling); renumber(); }
});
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
    const money = v => '₹' + Number(v).toLocaleString('en-IN');
    const row = t => d.rows.filter(x => x.type === t).map(x => `<tr><td>${x.name}</td><td class="text-end">${money(x.monthly)}</td></tr>`).join('');
    document.getElementById('pvOut').innerHTML = `<div class="row g-2"><div class="col-md-4"><table class="table table-sm"><thead><tr><th>Earnings</th><th></th></tr></thead>${row('earning')}<tr class="fw-bold"><td>Gross</td><td class="text-end">${money(d.gross)}</td></tr></table></div>
        <div class="col-md-4"><table class="table table-sm"><thead><tr><th>Deductions</th><th></th></tr></thead>${row('deduction')}<tr class="fw-bold"><td>Net pay</td><td class="text-end">${money(d.net)}</td></tr></table></div>
        <div class="col-md-4"><table class="table table-sm"><thead><tr><th>Employer</th><th></th></tr></thead>${row('employer')}<tr class="fw-bold"><td>Monthly CTC</td><td class="text-end">${money(d.ctc_monthly)}</td></tr></table></div></div>`
        + (Math.abs(d.difference) > 0.5 ? `<div class="text-danger">Fixed earnings differ from gross by ${money(d.difference)} – add a Balance component.</div>` : '');
});
</script>
@endpush
