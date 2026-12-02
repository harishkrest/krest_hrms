<?php

namespace App\Models;

use App\Concerns\HasApprovals;
use App\Contracts\Approvable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MaterialPass extends Model implements Approvable
{
    use \App\Concerns\BelongsToCompany;
    use HasApprovals;

    protected $guarded = ['id'];
    protected $casts = ['is_returnable' => 'boolean', 'expected_return_date' => 'date', 'actual_return_date' => 'date'];

    protected static function booted(): void
    {
        static::creating(function (MaterialPass $p) {
            $p->pass_number ??= 'MP'.now()->format('ymd').str_pad((string) (static::whereDate('created_at', today())->count() + 1), 3, '0', STR_PAD_LEFT);
        });
    }

    public function items(): HasMany { return $this->hasMany(MaterialPassItem::class); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }

    public function approvalModule(): string { return 'material_pass'; }
    public function approvalValue(): float { return 1; }
    public function approvalRequester(): ?Employee { return $this->employee; }
    public function approvalTitle(): string { return 'Material Pass'; }
    public function approvalSubtitle(): string
    {
        return config("hrms.material_pass_types.{$this->pass_type}", $this->pass_type).' - '.$this->items()->count().' item(s)';
    }

    public function onApprovalCompleted(string $status, ?string $remarks = null): void
    {
        $this->update(['status' => $status]);
    }
}
