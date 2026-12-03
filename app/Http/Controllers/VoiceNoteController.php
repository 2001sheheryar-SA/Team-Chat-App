<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreVoiceNoteRequest;
use App\Http\Resources\VoiceNoteResource;
use App\Models\VoiceNote;
use App\Services\VoiceNoteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class VoiceNoteController extends Controller
{
    public function __construct(private readonly VoiceNoteService $voiceNotes)
    {
    }

    /**
     * POST /voice-notes
     * Stores the recording as "pending". The frontend then sends the message with the
     * returned id, and the messages module links the two (VoiceNoteService::attachToMessage).
     */
    public function store(StoreVoiceNoteRequest $request): JsonResponse
    {
        $note = $this->voiceNotes->store(
            $request->user(),
            $request->channel(),
            $request->recording(),
            (int) $request->input('duration'),
            $request->waveform(),
        );

        return Response::success('Voice note uploaded successfully.', new VoiceNoteResource($note), 201);
    }

    /**
     * GET /voice-notes/{voiceNote}
     * Details with fresh signed links (use this when a link has expired).
     */
    public function show(Request $request, string $voiceNote): JsonResponse
    {
        $note = VoiceNote::findOrFail($voiceNote);

        Gate::forUser($request->user())->authorize('view', $note);

        return Response::success('Voice note retrieved successfully.', new VoiceNoteResource($note));
    }

    /**
     * GET /voice-notes/{voiceNote}/file  (signed link, no Authorization header needed)
     * This is what the <audio> element and the download link open. Supports Range requests,
     * so the player can seek.
     */
    public function file(Request $request, string $voiceNote): SymfonyResponse
    {
        $note = VoiceNote::findOrFail($voiceNote);

        $disk = Storage::disk((string) $note->disk);
        abort_unless($disk->exists((string) $note->path), 404);

        $headers = [
            'Content-Type' => (string) $note->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ];

        $filename = 'voice-note-'.$note->getKey().'.'.$note->extension;
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        if (config('filesystems.disks.'.$note->disk.'.driver') === 'local') {
            return response()
                ->file($disk->path((string) $note->path), $headers)
                ->setContentDisposition($disposition, $filename)
                ->setPrivate()
                ->setMaxAge(300);
        }

        return $disk->response((string) $note->path, $filename, $headers, $disposition);
    }

    /**
     * DELETE /voice-notes/{voiceNote}
     * The recorder may discard a note that has not been sent yet (for example "cancel recording").
     * A sent voice note is removed together with its message.
     */
    public function destroy(Request $request, string $voiceNote): JsonResponse
    {
        $note = VoiceNote::findOrFail($voiceNote);

        Gate::forUser($request->user())->authorize('delete', $note);

        $this->voiceNotes->purge($note);

        return Response::success('Voice note deleted successfully.', null);
    }
}
