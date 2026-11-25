<?php

namespace Modules\Audit\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Modules\Audit\Application\Services\AuditSanitizer;

abstract class AppendOnlyAuditModel extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            foreach (['metadata', 'before_values', 'after_values'] as $field) {
                $value = $model->getAttribute($field);

                if (is_array($value)) {
                    $model->setAttribute($field, app(AuditSanitizer::class)->sanitize($value));
                }
            }
        });

        static::updating(function (): never {
            throw new LogicException('Audit records are append-only.');
        });

        static::deleting(function (): never {
            throw new LogicException('Audit records are append-only.');
        });
    }
}
