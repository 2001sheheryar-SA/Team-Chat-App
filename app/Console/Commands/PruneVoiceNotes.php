<?php

namespace App\Console\Commands;

use App\Models\VoiceNote;
use App\Services\VoiceNoteService;
use Illuminate\Console\Command;
use Throwable;

class PruneVoiceNotes extends Command
{
    protected $signature = 'voice:prune {--hours= : Delete pending voice notes older than this many hours}';

    protected $description = 'Delete voice notes that were recorded but never sent with a message';

    public function handle(VoiceNoteService $service): int
    {
        $hours = (int) ($this->option('hours') ?: config('voice.pending_ttl_hours'));
        $cutoff = now()->subHours($hours);

        $deleted = 0;
        $failed = 0;
        $batchSize = 200;

        do {
            $batch = VoiceNote::where('status', VoiceNote::STATUS_PENDING)
                ->where('created_at', '<', $cutoff)
                ->limit($batchSize)
                ->get();

            $removed = 0;

            foreach ($batch as $note) {
                try {
                    $service->purge($note);
                    $removed++;
                    $deleted++;
                } catch (Throwable $e) {
                    $failed++;
                    report($e);
                }
            }
        } while ($removed > 0 && $batch->count() === $batchSize);

        $this->info("Deleted {$deleted} unused voice note(s). Failed: {$failed}.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
