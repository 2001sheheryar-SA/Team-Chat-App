<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\VoiceNote;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class VoiceNoteService
{
    public function __construct(private readonly VoiceInspector $inspector)
    {
    }

    /**
     * Validates, stores and records one voice note (status "pending" until a message uses it).
     *
     * @param  int  $duration  seconds, as measured by the frontend (replaced by the real value when ffprobe is configured)
     * @param  array<int, int>|null  $waveform  peaks 0..100 for the player
     */
    public function store(
        Authenticatable $user,
        Channel $channel,
        UploadedFile $file,
        int $duration,
        ?array $waveform = null,
    ): VoiceNote {
        $result = $this->inspector->inspect($file);

        if (! $result['ok']) {
            $this->fail((string) $result['error'], 'file');
        }

        // A verified duration (ffprobe) wins over the one the client sent.
        $duration = $result['duration'] ?? $duration;
        $min = (int) config('voice.min_duration_seconds');
        $max = (int) config('voice.max_duration_seconds');

        if ($duration < $min) {
            $this->fail('The voice note is too short.', 'duration');
        }
        if ($duration > $max) {
            $this->fail("A voice note can be at most {$max} seconds long.", 'duration');
        }

        $diskName = (string) config('voice.disk');
        $directory = sprintf(
            '%s/%s/%s',
            $channel->company_id ?: 'none',
            (string) $channel->getKey(),
            now()->format('Y/m')
        );

        // The stored name is random and the extension comes from the verified content,
        // so nothing the user typed ever becomes part of a path.
        $storedName = Str::uuid()->toString().'.'.$result['extension'];
        $checksum = hash_file('sha256', (string) $file->getRealPath());

        $path = Storage::disk($diskName)->putFileAs($directory, $file, $storedName);

        if ($path === false) {
            throw new RuntimeException('The voice note could not be stored.');
        }

        try {
            return VoiceNote::create([
                'company_id' => (string) $channel->company_id,
                'channel_id' => (string) $channel->getKey(),
                'message_id' => null,
                'uploader_id' => (string) $user->getAuthIdentifier(),
                'disk' => $diskName,
                'path' => $path,
                'mime_type' => $result['mime'],
                'extension' => $result['extension'],
                'size' => (int) $file->getSize(),
                'duration' => $duration,
                'waveform' => $this->cleanWaveform($waveform),
                'checksum' => $checksum,
                'status' => VoiceNote::STATUS_PENDING,
            ]);
        } catch (Throwable $e) {
            Storage::disk($diskName)->delete($path);

            throw $e;
        }
    }

    /**
     * Called by the messages module when a voice message is sent.
     * Checks the note, then links it to the message. One note belongs to one message.
     */
    public function attachToMessage(string $voiceNoteId, string $messageId, Channel $channel, string $userId): VoiceNote
    {
        if (preg_match('/^[a-f0-9]{24}$/i', $voiceNoteId) !== 1) {
            $this->fail('The voice note id is invalid.', 'voice_note_id');
        }

        $note = VoiceNote::find($voiceNoteId);

        if ($note === null) {
            $this->fail('The voice note was not found.', 'voice_note_id');
        }
        if ((string) $note->uploader_id !== $userId) {
            $this->fail('You can only send voice notes that you recorded.', 'voice_note_id');
        }

        if ($note->status === VoiceNote::STATUS_ATTACHED) {
            return $this->copyToMessage($note, $messageId, $channel);
        }
        if ((string) $note->channel_id !== (string) $channel->getKey()) {
            $this->fail('The voice note was uploaded to a different channel.', 'voice_note_id');
        }

        // The status is part of the filter, so two requests cannot attach the same note twice.
        $updated = VoiceNote::where('_id', $voiceNoteId)
            ->where('status', VoiceNote::STATUS_PENDING)
            ->update([
                'status' => VoiceNote::STATUS_ATTACHED,
                'message_id' => $messageId,
                'attached_at' => now(),
            ]);

        if ($updated < 1) {
            $this->fail('The voice note is already used by another message.', 'voice_note_id');
        }

        return VoiceNote::findOrFail($voiceNoteId);
    }


        /**
     * Re-sends an already used voice note: copies the file so each message owns its own file.
     */
    private function copyToMessage(VoiceNote $source, string $messageId, Channel $channel): VoiceNote
    {
        if ((string) $source->company_id !== (string) $channel->company_id) {
            $this->fail('This voice note cannot be sent in this company.', 'voice_note_id');
        }

        $disk = Storage::disk((string) $source->disk);

        if (! $disk->exists((string) $source->path)) {
            $this->fail('The original voice note file is no longer available.', 'voice_note_id');
        }

        $newPath = sprintf(
            '%s/%s/%s/%s.%s',
            $channel->company_id ?: 'none',
            (string) $channel->getKey(),
            now()->format('Y/m'),
            Str::uuid()->toString(),
            $source->extension
        );

        if (! $disk->copy((string) $source->path, $newPath)) {
            throw new RuntimeException('The voice note could not be copied.');
        }

        try {
            return VoiceNote::create([
                'company_id'  => (string) $channel->company_id,
                'channel_id'  => (string) $channel->getKey(),
                'message_id'  => $messageId,
                'uploader_id' => (string) $source->uploader_id,
                'disk'        => $source->disk,
                'path'        => $newPath,
                'mime_type'   => $source->mime_type,
                'extension'   => $source->extension,
                'size'        => $source->size,
                'duration'    => $source->duration,
                'waveform'    => $source->waveform,
                'checksum'    => $source->checksum,
                'status'      => VoiceNote::STATUS_ATTACHED,
                'attached_at' => now(),
            ]);
        } catch (Throwable $e) {
            $disk->delete($newPath);

            throw $e;
        }
    }

    /**
     * For message lists: one query for many messages, keyed by message id (avoids N+1).
     *
     * @param  array<int, string>  $messageIds
     * @return Collection<string, VoiceNote>
     */
    public function forMessages(array $messageIds): Collection
    {
        if ($messageIds === []) {
            return new Collection();
        }

        return VoiceNote::whereIn('message_id', array_map('strval', $messageIds))
            ->get()
            ->keyBy(fn (VoiceNote $note) => (string) $note->message_id);
    }

    /**
     * Removes the voice notes of a deleted message (call from the message delete flow).
     */
    public function deleteForMessage(string $messageId): int
    {
        return $this->deleteForMessages([$messageId]);
    }

    /**
     * Also used by the retention job.
     *
     * @param  array<int, string>  $messageIds
     */
    public function deleteForMessages(array $messageIds): int
    {
        if ($messageIds === []) {
            return 0;
        }

        $count = 0;

        VoiceNote::whereIn('message_id', array_map('strval', $messageIds))
            ->get()
            ->each(function (VoiceNote $note) use (&$count) {
                $this->purge($note);
                $count++;
            });

        return $count;
    }

    /**
     * Deletes the stored file first, then the record. If the storage delete fails the
     * record stays, so a later prune run can try again instead of losing track of the file.
     */
    public function purge(VoiceNote $note): void
    {
        Storage::disk((string) $note->disk)->delete((string) $note->path);

        $note->delete();
    }

    /**
     * @param  array<int, mixed>|null  $waveform
     * @return array<int, int>|null
     */
    private function cleanWaveform(?array $waveform): ?array
    {
        if ($waveform === null || $waveform === []) {
            return null;
        }

        return array_map(
            fn ($peak) => max(0, min(100, (int) round((float) $peak))),
            array_slice(array_values($waveform), 0, (int) config('voice.waveform_max_points'))
        );
    }

    private function fail(string $message, string $field): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
