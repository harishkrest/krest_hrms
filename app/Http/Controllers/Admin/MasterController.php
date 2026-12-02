<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;

/**
 * Shared list + modal create/edit for configuration masters
 * (branches, departments, grades, designations, shifts, leave types ...).
 *
 * A subclass declares its fields once; the generic view
 * resources/views/masters/index.blade.php renders table and form.
 *
 * Field definition:
 *   'name' => ['label' => 'Name', 'type' => 'text|number|select|checkbox|time|date|textarea|color|multiselect',
 *              'rules' => 'required|string', 'options' => [value => label], 'col' => 6, 'help' => '...']
 */
abstract class MasterController extends Controller
{
    /** @return class-string<Model> */
    abstract protected function model(): string;
    abstract protected function title(): string;
    abstract protected function routeBase(): string;
    abstract protected function fields(): array;

    /** @return array<string, callable(Model): (string|HtmlString)> */
    abstract protected function columns(): array;

    protected bool $companyScoped = true;
    protected string $icon = 'gear';
    protected ?string $description = null;

    protected function query(): Builder
    {
        $q = ($this->model())::query();
        if ($this->companyScoped) {
            $q->where('company_id', $this->companyId());
        }
        return $q->latest('id');
    }

    protected function searchColumns(): array
    {
        return ['name', 'code'];
    }

    public function index(Request $request)
    {
        $rows = $this->query()
            ->when($request->q, function ($q, $term) {
                $q->where(function ($w) use ($term) {
                    foreach ($this->searchColumns() as $c) $w->orWhere($c, 'like', "%{$term}%");
                });
            })
            ->paginate(25)->withQueryString();

        return view('masters.index', [
            'title' => $this->title(),
            'icon' => $this->icon,
            'description' => $this->description,
            'routeBase' => $this->routeBase(),
            'fields' => $this->fields(),
            'columns' => $this->columns(),
            'rows' => $rows,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateFields($request);
        if ($this->companyScoped) {
            $data['company_id'] = $this->companyId();
        }
        $model = ($this->model())::create($this->beforeSave($data, null));
        $this->afterSave($model, $request);
        return back()->with('success', $this->title().' saved.');
    }

    public function update(Request $request, int $id)
    {
        $model = $this->query()->findOrFail($id);
        $data = $this->validateFields($request, $model);
        $model->update($this->beforeSave($data, $model));
        $this->afterSave($model, $request);
        return back()->with('success', $this->title().' updated.');
    }

    public function destroy(int $id)
    {
        $model = $this->query()->findOrFail($id);
        try {
            $model->delete();
        } catch (QueryException) {
            return back()->with('error', 'This record is in use and cannot be deleted. Mark it inactive instead.');
        }
        return back()->with('success', $this->title().' deleted.');
    }

    protected function validateFields(Request $request, ?Model $model = null): array
    {
        $rules = [];
        foreach ($this->fields() as $name => $f) {
            $r = $f['rules'] ?? 'nullable';
            if (is_string($r)) {
                // unique:table,column -> unique within this company, ignoring the current row on update
                $ignore = $model ? $model->getKey() : 'NULL';
                $r = preg_replace('/unique:([a-z_]+),([a-z_]+)/', 'unique:$1,$2,'.$ignore.',id,company_id,'.$this->companyId(), $r);
            }
            if (($f['type'] ?? 'text') === 'checkbox') {
                continue;
            }
            $rules[$name] = $r;
            if (($f['type'] ?? '') === 'multiselect') {
                $rules[$name.'.*'] = 'nullable';
            }
        }
        $data = $request->validate($rules);
        foreach ($this->fields() as $name => $f) {
            if (($f['type'] ?? 'text') === 'checkbox') {
                $data[$name] = $request->boolean($name);
            }
        }
        return $data;
    }

    protected function beforeSave(array $data, ?Model $model): array
    {
        return $data;
    }

    protected function afterSave(Model $model, Request $request): void {}

    protected static function badge(bool $on, string $yes = 'Active', string $no = 'Inactive'): HtmlString
    {
        return new HtmlString($on
            ? '<span class="badge bg-success-subtle text-success">'.e($yes).'</span>'
            : '<span class="badge bg-secondary-subtle text-secondary">'.e($no).'</span>');
    }

    protected static function money($v): string
    {
        return '₹'.number_format((float) $v, 0);
    }
}
