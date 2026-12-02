<?php

namespace App\Concerns;

use App\Models\AuditLog;

/**
 * Writes an audit_logs row for every create / update / delete (PRD §23).
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn ($m) => $m->writeAudit('created', [], $m->getAttributes()));
        static::updated(function ($m) {
            $changes = $m->getChanges();
            unset($changes['updated_at']);
            if ($changes) {
                $m->writeAudit('updated', array_intersect_key($m->getOriginal(), $changes), $changes);
            }
        });
        static::deleted(fn ($m) => $m->writeAudit('deleted', $m->getOriginal(), []));
    }

    protected function writeAudit(string $action, array $old, array $new): void
    {
        $hidden = array_merge($this->getHidden(), ['password', 'remember_token']);
        AuditLog::create([
            'user_id'        => auth()->id(),
            'action'         => $action,
            'auditable_type' => static::class,
            'auditable_id'   => $this->getKey(),
            'old_values'     => array_diff_key($old, array_flip($hidden)),
            'new_values'     => array_diff_key($new, array_flip($hidden)),
            'ip_address'     => request()?->ip(),
            'user_agent'     => substr((string) request()?->userAgent(), 0, 250),
        ]);
    }
}
