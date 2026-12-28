<?php

declare(strict_types=1);

namespace Database\Seeders;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Modules\Audit\Infrastructure\Persistence\Models\AppendOnlyAuditModel;

/**
 * Records what the demo seeder creates in `demo_content_records`, so
 * `php artisan inside:demo-purge` can remove exactly that content.
 *
 * While recording, every Eloquent model created in this process is written to
 * the ledger, including rows the module services create on the seeder's
 * behalf (revisions, review tasks, notifications, payments…). Rows a service
 * writes without Eloquent are recorded explicitly with {@see recordRow()}.
 * The append-only audit trail is never recorded: it stays.
 */
final class DemoContentLedger
{
    public const TABLE = 'demo_content_records';

    public const FILES = '_files';

    public const SECTIONS = '_sections';

    public const LABEL_ACCOUNT = 'account';

    private bool $recording = false;

    private bool $listening = false;

    private ?string $label = null;

    public static function available(): bool
    {
        return Schema::hasTable(self::TABLE);
    }

    /** Starts recording every model this process creates, tagged with the current label. */
    public function start(): void
    {
        if (! $this->listening) {
            Event::listen('eloquent.created: *', function (string $event, array $payload): void {
                $model = $payload[0] ?? null;
                if ($this->recording && $model instanceof Model) {
                    $this->record($model);
                }
            });
            $this->listening = true;
        }
        $this->recording = true;
    }

    public function stop(): void
    {
        $this->recording = false;
        $this->label = null;
    }

    /** Tags the rows recorded from now on with a seeding section, e.g. `owner`. */
    public function label(?string $label): void
    {
        $this->label = $label;
    }

    /**
     * Runs a callback without recording: used for the scheduled jobs the seeder
     * runs early (availability questions, continuation questions), which may
     * also touch content that is not demo content.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public function paused(Closure $callback): mixed
    {
        $was = $this->recording;
        $this->recording = false;
        try {
            return $callback();
        } finally {
            $this->recording = $was;
        }
    }

    public function record(Model $model, ?string $label = null): void
    {
        if ($model instanceof AppendOnlyAuditModel || $model->getKey() === null) {
            return;
        }

        $this->recordRow($model->getTable(), $model->getKeyName(), (string) $model->getKey(), label: $label, model: $model::class);
    }

    /** Re-tags a recorded model, e.g. a demo login account. */
    public function tag(Model $model, string $label): void
    {
        $this->record($model, $label);
        DB::table(self::TABLE)->where('table_name', $model->getTable())->where('key_name', $model->getKeyName())
            ->where('key_value', (string) $model->getKey())->update(['label' => $label]);
    }

    /**
     * A row written without Eloquent. With a guard column, the purge removes the
     * row only while that column still holds the value it has now.
     */
    public function recordRow(string $table, string $keyName, string $keyValue, ?string $guardColumn = null, ?string $label = null, ?string $model = null): void
    {
        $guardHash = null;
        if ($guardColumn !== null) {
            $guardHash = self::hash(DB::table($table)->where($keyName, $keyValue)->value($guardColumn));
        }

        DB::table(self::TABLE)->insertOrIgnore([
            'table_name' => $table,
            'key_name' => $keyName,
            'key_value' => $keyValue,
            'model' => $model,
            'label' => $label ?? $this->label,
            'guard_column' => $guardColumn,
            'guard_hash' => $guardHash,
            'created_at' => now(),
        ]);
    }

    /** A file stored outside any recorded row's path column (e.g. a payment QR code). */
    public function recordFile(string $disk, string $path): void
    {
        $this->recordRow(self::FILES, $disk, $path);
    }

    public function markSection(string $section): void
    {
        $this->recordRow(self::SECTIONS, 'section', $section, label: $section);
    }

    public function hasSection(string $section): bool
    {
        return self::available() && DB::table(self::TABLE)->where('table_name', self::SECTIONS)->where('key_value', $section)->exists();
    }

    public function owns(Model $model): bool
    {
        return self::available() && DB::table(self::TABLE)->where('table_name', $model->getTable())
            ->where('key_value', (string) $model->getKey())->exists();
    }

    /** @return list<string> */
    public function ids(string $table): array
    {
        if (! self::available()) {
            return [];
        }

        return DB::table(self::TABLE)->where('table_name', $table)->pluck('key_value')->map(fn (mixed $id): string => (string) $id)->all();
    }

    public static function hash(mixed $value): string
    {
        return hash('sha256', is_scalar($value) || $value === null ? (string) $value : (string) json_encode($value));
    }
}
