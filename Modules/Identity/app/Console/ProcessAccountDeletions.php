<?php

namespace Modules\Identity\Console;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\CustomerDeletionParticipant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * FR-AUTH-07: runs each module's deletion step for confirmed deletion
 * requests and records which steps are complete. Steps without a registered
 * participant (financial anonymisation, retention policy — GAP-014) stay
 * pending, so the request is never reported complete prematurely.
 */
final class ProcessAccountDeletions extends Command
{
    protected $signature = 'identity:process-deletions';

    protected $description = 'Apply module integrations for confirmed customer account deletions.';

    public function handle(AuditRecorder $audit): int
    {
        /** @var array<string, CustomerDeletionParticipant> $participants */
        $participants = [];
        foreach (app()->tagged('inside.customer_deletion_participants') as $participant) {
            if ($participant instanceof CustomerDeletionParticipant) {
                $participants[$participant->key()] = $participant;
            }
        }

        $requests = DB::table('account_deletion_requests')->where('status', 'awaiting_integrations')->orderBy('confirmed_at')->get();
        $completedSteps = 0;

        foreach ($requests as $request) {
            /** @var list<string> $pending */
            $pending = json_decode((string) $request->pending_integrations, true) ?: [];
            $remaining = [];

            foreach ($pending as $key) {
                if (! isset($participants[$key])) {
                    $remaining[] = $key;

                    continue;
                }
                try {
                    $participants[$key]->handle((string) $request->user_id);
                    $completedSteps++;
                    $audit->record('customer.deletion_step_completed', null, 'account_deletion_request', (string) $request->id, ['step' => $key]);
                } catch (Throwable $exception) {
                    report($exception);
                    $remaining[] = $key;
                }
            }

            DB::table('account_deletion_requests')->where('id', $request->id)->update([
                'pending_integrations' => json_encode($remaining, JSON_THROW_ON_ERROR),
                'status' => $remaining === [] ? 'integrations_completed' : 'awaiting_integrations',
                'updated_at' => now(),
            ]);
        }

        $this->info('Deletion steps completed: '.$completedSteps);

        return self::SUCCESS;
    }
}
