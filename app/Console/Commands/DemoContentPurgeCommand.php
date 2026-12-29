<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\DemoContentLedger;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use stdClass;
use Throwable;

/**
 * Removes the demo content before launch: every row and file recorded in
 * `demo_content_records` by DemoAccountSeeder, the notifications sent to the
 * demo accounts, and (unless --keep-accounts) the demo accounts with what was
 * made in the app with them. Rows are deleted children first; a row another
 * record still needs is kept, reported, and retried on the next run. The
 * append-only audit trail is never touched.
 */
class DemoContentPurgeCommand extends Command
{
    protected $signature = 'inside:demo-purge
        {--keep-accounts : Keep the demo login accounts (their seeded content is still removed)}
        {--force : Delete without asking for confirmation}';

    protected $description = 'Delete all demo content, its files and the demo accounts created by DemoAccountSeeder.';

    private const MAX_PASSES = 25;

    /** Columns holding a stored file, with the disk when no `*disk` column names it. */
    private const FILE_COLUMNS = [
        'path' => 'disk', 'display_path' => 'display_disk', 'logo_path' => 'public', 'cover_path' => 'public',
        'image_path' => 'public', 'profile_image_path' => 'public', 'proof_path' => 'local',
    ];

    public function handle(): int
    {
        if (! DemoContentLedger::available()) {
            $this->error('The demo content ledger table is missing. Run `php artisan migrate` first.');

            return self::FAILURE;
        }

        $keepAccounts = (bool) $this->option('keep-accounts');
        $ledger = DB::table(DemoContentLedger::TABLE)->orderByDesc('id')->get();
        $rows = $ledger->reject(fn (object $row): bool => in_array($row->table_name, [DemoContentLedger::FILES, DemoContentLedger::SECTIONS], true))
            ->reject(fn (object $row): bool => $keepAccounts && $row->label === DemoContentLedger::LABEL_ACCOUNT);
        $userIds = $this->idsOf($rows, 'identity_users');
        $staffIds = $this->idsOf($rows, 'staff_users');
        $accountIds = $this->idsOf($ledger->where('label', DemoContentLedger::LABEL_ACCOUNT), 'identity_users');

        if ($ledger->isEmpty()) {
            $this->info('No demo content is recorded. Nothing to delete.');

            return self::SUCCESS;
        }

        $this->table(['Table', 'Rows'], $rows->countBy('table_name')->sortKeys()->map(fn (int $count, string $table): array => [$table, $count])->values()->all());
        $this->line($keepAccounts ? 'The demo login accounts are kept.' : 'The demo login accounts and what was made with them in the app are deleted too.');
        if (! $this->option('force') && ! $this->confirm('Delete this demo content permanently?')) {
            $this->warn('Nothing was deleted.');

            return self::FAILURE;
        }

        $entries = $rows->map(fn (object $row): array => [
            'ledger_id' => (int) $row->id, 'table' => (string) $row->table_name, 'key' => (string) $row->key_name,
            'id' => (string) $row->key_value, 'guard_column' => $row->guard_column, 'guard_hash' => $row->guard_hash,
        ])->values();
        if ($userIds !== []) {
            // Ledger entries first, so a row both recorded and found here keeps its ledger id.
            $entries = $entries->concat($this->appMadeContent($userIds));
        }
        $entries = $entries->unique(fn (array $entry): string => $entry['table'].'|'.$entry['id'])->values();

        $this->deleteUnlinkedRows($rows, $userIds, $accountIds, $staffIds);
        $files = $entries->mapWithKeys(fn (array $entry, int $index): array => [$index => $this->filesOf($entry)])->all();
        [$deleted, $kept, $changed] = $this->deleteEntries($entries->all());

        $removedFiles = 0;
        foreach ($deleted as $index) {
            foreach ($files[$index] as [$disk, $path]) {
                $removedFiles += $this->deleteFile($disk, $path) ? 1 : 0;
            }
        }
        $ledgerIds = collect(array_merge($deleted, $changed))->map(fn (int $index): ?int => $entries[$index]['ledger_id'] ?? null)->filter()->all();
        foreach (array_chunk($ledgerIds, 500) as $chunk) {
            DB::table(DemoContentLedger::TABLE)->whereIn('id', $chunk)->delete();
        }
        $removedFiles += $this->deleteRecordedFiles($ledger);

        $remaining = DB::table(DemoContentLedger::TABLE)->whereNotIn('table_name', [DemoContentLedger::FILES, DemoContentLedger::SECTIONS])
            ->where(fn ($query) => $query->whereNull('label')->orWhere('label', '!=', DemoContentLedger::LABEL_ACCOUNT))->count();
        if ($remaining === 0) {
            DB::table(DemoContentLedger::TABLE)->where('table_name', DemoContentLedger::SECTIONS)->delete();
        }

        $this->info(sprintf('Deleted %d demo rows and %d files.', count($deleted), $removedFiles));
        if ($kept !== []) {
            $this->warn('Kept because other data still uses them (run the command again after removing that data):');
            $this->table(['Table', 'Rows'], collect($kept)->map(fn (int $index): string => $entries[$index]['table'])->countBy()
                ->map(fn (int $count, string $table): array => [$table, $count])->values()->all());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, stdClass>  $rows
     * @return list<string>
     */
    private function idsOf(Collection $rows, string $table): array
    {
        return $rows->where('table_name', $table)->pluck('key_value')->map(fn (mixed $id): string => (string) $id)->values()->all();
    }

    /**
     * Content a tester made in the app with a demo account, which the ledger
     * cannot know about: removed with the account, children first.
     *
     * @param  list<string>  $userIds
     * @return Collection<int, array<string, mixed>>
     */
    private function appMadeContent(array $userIds): Collection
    {
        $listingIds = DB::table('listings')->whereIn('owner_user_id', $userIds)->pluck('id')->all();
        $inquiryIds = DB::table('brokerage_inquiries')->whereIn('seeker_user_id', $userIds)->pluck('id')->all();
        $paymentIds = DB::table('payments')->whereIn('payer_user_id', $userIds)->pluck('id')->all();
        $sources = [
            ['listing_images', 'listing_id', $listingIds],
            ['social_publication_requests', 'listing_id', $listingIds],
            ['brokerage_inquiry_activities', 'inquiry_id', $inquiryIds],
            ['brokerage_inquiries', 'seeker_user_id', $userIds],
            ['brokerage_inquiries', 'listing_id', $listingIds],
            ['property_request_offers', 'listing_id', $listingIds],
            ['listings', 'owner_user_id', $userIds],
            ['brokerage_consents', 'user_id', $userIds],
            ['property_requests', 'seeker_user_id', $userIds],
            ['service_requests', 'requester_user_id', $userIds],
            ['payment_receipts', 'payment_id', $paymentIds],
            ['account_transactions', 'payer_user_id', $userIds],
            ['payments', 'payer_user_id', $userIds],
        ];

        $entries = collect();
        foreach ($sources as [$table, $column, $values]) {
            foreach (array_chunk($values, 500) as $chunk) {
                foreach (DB::table($table)->whereIn($column, $chunk)->pluck('id') as $id) {
                    $entries->push(['ledger_id' => null, 'table' => $table, 'key' => 'id', 'id' => (string) $id, 'guard_column' => null, 'guard_hash' => null]);
                }
            }
        }

        return $entries;
    }

    /**
     * Rows a service wrote without Eloquent, or a scheduled job created while
     * the ledger was paused, that point at demo content.
     *
     * @param  Collection<int, stdClass>  $rows
     * @param  list<string>  $userIds
     * @param  list<string>  $accountIds
     * @param  list<string>  $staffIds
     */
    private function deleteUnlinkedRows(Collection $rows, array $userIds, array $accountIds, array $staffIds): void
    {
        foreach (array_chunk(array_merge($this->idsOf($rows, 'subscriptions'), $this->idsOf($rows, 'payments')), 500) as $chunk) {
            DB::table('subscription_payment_applications')->whereIn('subscription_id', $chunk)->orWhereIn('payment_id', $chunk)->delete();
        }
        foreach (array_chunk($rows->pluck('key_value')->map(fn (mixed $id): string => (string) $id)->all(), 500) as $chunk) {
            DB::table('analytics_events')->whereIn('subject_id', $chunk)->delete();
        }
        foreach (array_chunk(array_values(array_unique(array_merge($userIds, $accountIds))), 500) as $chunk) {
            DB::table('notifications_inbox')->where('recipient_type', 'customer')->whereIn('recipient_id', $chunk)->delete();
        }
        foreach (array_chunk($staffIds, 500) as $chunk) {
            DB::table('notifications_inbox')->where('recipient_type', 'staff')->whereIn('recipient_id', $chunk)->delete();
        }
        foreach (array_chunk($userIds, 500) as $chunk) {
            DB::table('personal_access_tokens')->where('tokenable_type', (new User)->getMorphClass())->whereIn('tokenable_id', $chunk)->delete();
            foreach (['user_devices', 'consent_records', 'account_deletion_requests', 'otp_challenges'] as $table) {
                DB::table($table)->whereIn('user_id', $chunk)->delete();
            }
        }
        foreach (StaffUser::query()->whereIn('id', $staffIds)->get() as $staff) {
            $staff->syncRoles([]);
            $staff->syncPermissions([]);
        }
    }

    /**
     * Deletes rows newest first, repeating while progress is made so a row is
     * deleted once nothing references it any more.
     *
     * @param  list<array<string, mixed>>  $entries
     * @return array{0: list<int>, 1: list<int>, 2: list<int>} Deleted, kept because still referenced, and changed settings left in place.
     */
    private function deleteEntries(array $entries): array
    {
        $pending = array_keys($entries);
        $deleted = [];
        $skipped = [];
        foreach (range(1, self::MAX_PASSES) as $pass) {
            if ($pending === []) {
                break;
            }
            $failed = [];
            foreach ($pending as $index) {
                $entry = $entries[$index];
                $row = DB::table($entry['table'])->where($entry['key'], $entry['id']);
                if ($entry['guard_column'] !== null) {
                    $current = (clone $row)->value($entry['guard_column']);
                    if ($current !== null && DemoContentLedger::hash($current) !== $entry['guard_hash']) {
                        $skipped[] = $index;

                        continue;
                    }
                }
                try {
                    $row->delete();
                    $deleted[] = $index;
                } catch (QueryException) {
                    $failed[] = $index;
                }
            }
            if (count($failed) === count($pending)) {
                break;
            }
            $pending = $failed;
        }

        if ($skipped !== []) {
            $this->warn(sprintf('%d shared settings were changed in the dashboard after seeding: they are kept and no longer treated as demo content.', count($skipped)));
        }

        return [$deleted, array_values(array_diff($pending, $deleted, $skipped)), $skipped];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return list<array{0: string, 1: string}>
     */
    private function filesOf(array $entry): array
    {
        $row = (array) (DB::table($entry['table'])->where($entry['key'], $entry['id'])->first() ?? []);
        $files = [];
        foreach ($row as $column => $value) {
            if (! is_string($value) || $value === '' || ! Str::endsWith($column, 'path')) {
                continue;
            }
            $disk = self::FILE_COLUMNS[$column] ?? null;
            $disk = $disk !== null && array_key_exists($disk, $row) ? (string) $row[$disk] : $disk;
            foreach ($disk === null ? ['public', 'local'] : [$disk] as $candidate) {
                $files[] = [$candidate, $value];
            }
        }

        return $files;
    }

    /**
     * Files recorded on their own, deleted once no setting refers to them.
     *
     * @param  Collection<int, stdClass>  $ledger
     */
    private function deleteRecordedFiles(Collection $ledger): int
    {
        $removed = 0;
        foreach ($ledger->where('table_name', DemoContentLedger::FILES) as $file) {
            $stillUsed = DB::table('payment_settings')->where('value', 'like', '%'.str_replace('/', '\\\\/', (string) $file->key_value).'%')->exists()
                || DB::table('payment_settings')->where('value', 'like', '%'.$file->key_value.'%')->exists();
            if ($stillUsed) {
                continue;
            }
            $removed += $this->deleteFile((string) $file->key_name, (string) $file->key_value) ? 1 : 0;
            DB::table(DemoContentLedger::TABLE)->where('id', $file->id)->delete();
        }

        return $removed;
    }

    private function deleteFile(string $disk, string $path): bool
    {
        try {
            $storage = Storage::disk($disk);

            return $storage->exists($path) && $storage->delete($path);
        } catch (Throwable) {
            return false;
        }
    }
}
