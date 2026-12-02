{{--
  Customised salary structure editor (create employee / revise / customise).
  Params: $structures (with items.component), $components, $selectedStructure (id|null),
          $overrides (collection of EmployeeSalaryComponent|null), $employeeId (int|null), $formId
--}}
@php
    $structJson = $structures->mapWithKeys(fn ($s) => [$s->id => $s->items->map(fn ($i) => [
        'salary_component_id' => $i->salary_component_id, 'code' => $i->component?->code, 'name' => $i->component?->name, 'type' => $i->component?->type,
        'calc_type' => $i->calc_type, 'amount' => (float) $i->amount, 'formula' => $i->formula, 'condition' => $i->condition,
    ])->values()]);
    $compJson = $components->map(fn ($c) => ['id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'type' => $c->type, 'stat' => $c->statutory_type,
        'calc_type' => $c->default_calc_type, 'amount' => (float) $c->default_value, 'formula' => $c->default_formula, 'condition' => $c->condition])->values();
    $ovJson = collect($overrides ?? [])->map(fn ($o) => ['salary_component_id' => $o->salary_component_id, 'calc_type' => $o->calc_type, 'amount' => (float) $o->amount,
        'formula' => $o->formula, 'condition' => $o->condition, 'is_excluded' => (bool) $o->is_excluded])->values();
    $uid = $formId ?? 'sal';
@endphp
<div class="salary-editor" id="{{ $uid }}" data-employee="{{ $employeeId }}">
    <div class="table-responsive"><table class="table table-sm align-middle mb-1">
        <thead><tr><th style="width:5%">Custom</th><th style="width:5%">Exclude</th><th>Component</th><th style="width:18%">Calculation</th><th style="width:24%">Value / formula</th><th style="width:20%">Condition</th></tr></thead>
        <tbody class="rows"></tbody>
    </table></div>
    <div class="d-flex gap-2 align-items-center flex-wrap">
        <select class="form-select form-select-sm add-comp" style="width:260px"><option value="">+ Add component for this employee…</option>
            @foreach ($components as $c)<option value="{{ $c->id }}">{{ $c->code }} – {{ $c->name }}</option>@endforeach</select>
        <button type="button" class="btn btn-sm btn-outline-primary btn-preview"><i class="bi bi-calculator"></i> Preview salary</button>
        <span class="small text-muted">Tick <b>Custom</b> to override a component for this employee only; the structure itself is not changed.</span>
    </div>
    <div class="preview small mt-2"></div>
</div>

@push('scripts')
<script>
(function () {
    const root = document.getElementById(@json($uid));
    const form = root.closest('form');
    const structures = @json($structJson), components = @json($compJson), overrides = @json($ovJson);
    const calcTypes = @json(\App\Models\SalaryStructureItem::CALC_TYPES);
    const tbody = root.querySelector('.rows');
    const structSel = form.querySelector('[name=salary_structure_id]');
    let n = 0;

    function row(item, ov) {
        const i = n++, custom = !!ov && !ov.is_excluded, excl = !!ov?.is_excluded, v = ov ?? item;
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td class="text-center"><input type="checkbox" class="form-check-input custom" name="components[${i}][customise]" value="1" ${custom ? 'checked' : ''}></td>
            <td class="text-center"><input type="checkbox" class="form-check-input" name="components[${i}][is_excluded]" value="1" ${excl ? 'checked' : ''}></td>
            <td><input type="hidden" name="components[${i}][salary_component_id]" value="${item.salary_component_id}">
                <b>${item.code}</b> <span class="small text-muted">${item.name} · ${item.type}</span></td>
            <td><select class="form-select form-select-sm" name="components[${i}][calc_type]">${Object.entries(calcTypes).map(([k, l]) => `<option value="${k}" ${v.calc_type === k ? 'selected' : ''}>${l}</option>`).join('')}</select></td>
            <td><input class="form-control form-control-sm" name="components[${i}][amount]" type="number" step="0.01" value="${v.amount ?? ''}" placeholder="amount / %">
                <input class="form-control form-control-sm font-monospace mt-1" name="components[${i}][formula]" value="${v.formula ?? ''}" placeholder="formula"></td>
            <td><input class="form-control form-control-sm font-monospace" name="components[${i}][condition]" value="${v.condition ?? ''}" placeholder="e.g. GROSS <= 21000"></td>`;
        const sync = () => tr.querySelectorAll('select, input[type=number], input.font-monospace').forEach(el => el.readOnly = el.disabled = !tr.querySelector('.custom').checked);
        tr.querySelector('.custom').addEventListener('change', sync);
        // disabled inputs are not posted, so re-enable on submit
        form.addEventListener('submit', () => tr.querySelectorAll('[disabled]').forEach(el => el.disabled = false));
        sync();
        tbody.appendChild(tr);
    }

    function render() {
        tbody.innerHTML = ''; n = 0;
        const items = structures[structSel?.value] ?? [];
        const seen = new Set();
        items.forEach(it => { seen.add(it.salary_component_id); row(it, overrides.find(o => o.salary_component_id === it.salary_component_id)); });
        overrides.filter(o => !seen.has(o.salary_component_id)).forEach(o => {
            const c = components.find(c => c.id === o.salary_component_id);
            if (c) row({ ...c, salary_component_id: c.id }, o);
        });
        if (!items.length) tbody.innerHTML = '<tr><td colspan="6" class="text-muted">Select a salary structure (or set Grade / Designation to auto-select).</td></tr>';
    }

    root.querySelector('.add-comp').addEventListener('change', e => {
        const c = components.find(c => c.id == e.target.value);
        if (c) { if (tbody.querySelector('td[colspan]')) tbody.innerHTML = ''; row({ ...c, salary_component_id: c.id }, { ...c, salary_component_id: c.id }); }
        e.target.value = '';
    });

    root.querySelector('.btn-preview').addEventListener('click', async () => {
        const fd = new FormData(form);
        tbody.querySelectorAll('[disabled]').forEach(el => fd.set(el.name, el.value));
        fd.delete('_method');
        if (root.dataset.employee) fd.set('employee_id', root.dataset.employee);
        const r = await fetch(@json(route('employees.salary-preview')), { method: 'POST', body: fd, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } });
        const out = root.querySelector('.preview');
        if (!r.ok) { out.innerHTML = '<span class="text-danger">Enter structure and monthly gross to preview.</span>'; return; }
        const d = await r.json(), money = v => '₹' + Number(v).toLocaleString('en-IN');
        const list = t => d.rows.filter(x => x.type === t).map(x => `<tr><td>${x.name}</td><td class="text-end">${money(x.monthly)}</td></tr>`).join('');
        out.innerHTML = `<div class="row g-2"><div class="col-md-4"><table class="table table-sm"><thead><tr><th>Earnings</th><th></th></tr></thead>${list('earning')}<tr class="fw-bold"><td>Gross</td><td class="text-end">${money(d.gross)}</td></tr></table></div>
            <div class="col-md-4"><table class="table table-sm"><thead><tr><th>Deductions</th><th></th></tr></thead>${list('deduction')}<tr class="fw-bold"><td>Net take-home</td><td class="text-end">${money(d.net)}</td></tr></table></div>
            <div class="col-md-4"><table class="table table-sm"><thead><tr><th>Employer</th><th></th></tr></thead>${list('employer')}<tr class="fw-bold"><td>Annual CTC (calc.)</td><td class="text-end">${money(d.ctc_annual)}</td></tr></table></div></div>`;
    });

    structSel?.addEventListener('change', render);
    // auto-pick structure from grade / designation / department / branch / category mapping
    const auto = async () => {
        if (!structSel || structSel.dataset.manual) return;
        const p = new URLSearchParams(['grade_id', 'designation_id', 'department_id', 'branch_id', 'employee_category'].map(k => [k, form.querySelector(`[name=${k}]`)?.value ?? '']));
        const r = await fetch(@json(route('employees.suggest-structure')) + '?' + p, { headers: { Accept: 'application/json' } });
        const d = await r.json();
        if (d.id) { structSel.value = d.id; render(); }
    };
    structSel?.addEventListener('change', () => structSel.dataset.manual = '1');
    ['grade_id', 'designation_id', 'department_id', 'branch_id', 'employee_category'].forEach(k => form.querySelector(`[name=${k}]`)?.addEventListener('change', auto));
    render();
})();
</script>
@endpush
