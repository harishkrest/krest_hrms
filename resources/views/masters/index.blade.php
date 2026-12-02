@extends('layouts.app')
@section('title', $title)

{{-- Generic master screen driven by MasterController::fields() / columns() --}}
@section('content')
@php
    // Raw values for the edit modal: dates as Y-m-d in app time zone (avoids UTC shift), arrays kept as arrays.
    $editData = function ($row) use ($fields) {
        $out = [];
        foreach ($fields as $k => $f) {
            $v = $row->getAttribute($k);
            if ($v instanceof \Carbon\CarbonInterface) $v = $v->format('Y-m-d');
            if (is_bool($v)) $v = $v ? 1 : 0;
            $out[$k] = $v;
        }
        return $out;
    };
@endphp
<div class="card">
    <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center py-3">
        <div>
            <h1 class="page-title fs-5"><i class="bi bi-{{ $icon }} me-1"></i>{{ \Illuminate\Support\Str::plural($title) }}</h1>
            @if ($description)<div class="small text-muted fw-normal">{{ $description }}</div>@endif
        </div>
        <div class="d-flex gap-2">
            <form class="d-flex"><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Search..."></form>
            <button class="btn btn-primary btn-sm text-nowrap" data-bs-toggle="modal" data-bs-target="#masterModal" data-mode="create">
                <i class="bi bi-plus-lg"></i> Add {{ $title }}</button>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr>
                @foreach ($columns as $label => $fn)<th>{{ $label }}</th>@endforeach
                <th class="text-end">Actions</th>
            </tr></thead>
            <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($columns as $fn)<td>{{ $fn($row) }}</td>@endforeach
                    <td class="text-end text-nowrap">
                        <button class="btn btn-sm btn-link text-primary" title="Edit" data-bs-toggle="modal" data-bs-target="#masterModal"
                                data-mode="edit" data-id="{{ $row->getKey() }}" data-row='@json($editData($row))'>
                            <i class="bi bi-pencil-square"></i></button>
                        <form method="POST" action="{{ route($routeBase.'.destroy', $row->getKey()) }}" class="d-inline" data-confirm="Delete this {{ strtolower($title) }}?">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-link text-danger" title="Delete"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) + 1 }}" class="text-center text-muted py-5">No records yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($rows->hasPages())<div class="card-footer bg-white">{{ $rows->links() }}</div>@endif
</div>

<div class="modal fade" id="masterModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="POST" class="modal-content" id="masterForm" data-store="{{ route($routeBase.'.store') }}" data-update="{{ url($routeBase) }}">
            @csrf
            <input type="hidden" name="_method" value="POST" id="methodField">
            <div class="modal-header"><h5 class="modal-title" id="masterTitle">{{ $title }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body"><div class="row g-3">
                @foreach ($fields as $name => $f)
                    @php $type = $f['type'] ?? 'text'; @endphp
                    <div class="col-md-{{ $f['col'] ?? 6 }}">
                        @if ($type === 'checkbox')
                            <div class="form-check form-switch mt-md-4">
                                <input class="form-check-input" type="checkbox" name="{{ $name }}" value="1" id="f_{{ $name }}" data-default="{{ ! empty($f['default']) ? 1 : 0 }}">
                                <label class="form-check-label" for="f_{{ $name }}">{{ $f['label'] }}</label>
                            </div>
                        @else
                            <label class="form-label small fw-medium" for="f_{{ $name }}">{{ $f['label'] }}
                                @if (str_contains($f['rules'] ?? '', 'required'))<span class="text-danger">*</span>@endif</label>
                            @if ($type === 'select')
                                <select class="form-select" name="{{ $name }}" id="f_{{ $name }}">
                                    <option value="">-- Select --</option>
                                    @foreach ($f['options'] as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                                </select>
                            @elseif ($type === 'multiselect')
                                <select class="form-select" name="{{ $name }}[]" id="f_{{ $name }}" multiple size="4">
                                    @foreach ($f['options'] as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                                </select>
                            @elseif ($type === 'textarea')
                                <textarea class="form-control" rows="2" name="{{ $name }}" id="f_{{ $name }}"></textarea>
                            @else
                                <input class="form-control {{ $type === 'color' ? 'form-control-color w-100' : '' }}" type="{{ $type }}"
                                       name="{{ $name }}" id="f_{{ $name }}" @isset($f['step']) step="{{ $f['step'] }}" @endisset>
                            @endif
                            @isset($f['help'])<div class="form-text">{{ $f['help'] }}</div>@endisset
                        @endif
                    </div>
                @endforeach
            </div></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.getElementById('masterModal').addEventListener('show.bs.modal', e => {
    const btn = e.relatedTarget, form = document.getElementById('masterForm');
    const editing = btn && btn.dataset.mode === 'edit';
    const row = editing ? JSON.parse(btn.dataset.row) : {};
    form.reset();
    form.action = editing ? form.dataset.update + '/' + btn.dataset.id : form.dataset.store;
    document.getElementById('methodField').value = editing ? 'PUT' : 'POST';
    document.getElementById('masterTitle').textContent = (editing ? 'Edit ' : 'Add ') + @json($title);

    form.querySelectorAll('[name]').forEach(el => {
        const key = el.name.replace('[]', '');
        if (['_token', '_method'].includes(key)) return;
        let v = row[key];
        if (el.type === 'checkbox') { el.checked = editing ? !!v : el.dataset.default === '1'; return; }
        if (el.multiple) {
            const vals = Array.isArray(v) ? v.map(String) : (v ? String(v).split(',') : []);
            [...el.options].forEach(o => o.selected = vals.includes(o.value));
            return;
        }
        if (v === null || v === undefined) v = '';
        if (el.type === 'date' && v) v = String(v).substring(0, 10);
        if (el.type === 'time' && v) v = String(v).substring(0, 5);
        el.value = v;
    });
});
</script>
@endpush
