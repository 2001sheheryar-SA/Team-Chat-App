<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SendMessageRequest;
use App\Http\Requests\UpdateMessageRequest;
use App\Http\Resources\MessageResource;
use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\Company;
use App\Models\Message;
use App\Services\DirectChannelMessageAuthorizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response as ResponseFacade;
use App\Services\MessageNotifier;
use App\Services\VoiceNoteService;
use App\Services\MessageAttachmentService;

class DirectChannelMessageController extends Controller
{
    public function __construct(
        private DirectChannelMessageAuthorizer $authorizer,
        private MessageAttachmentService $attachments,
    ) {}

    public function index(Request $request, Company $company, Channel $channel): JsonResponse
    {
        $this->authorizer->authorizeChannel($company, $channel, $request->user());

        $page = max(1, (int) $request->query('page', 1));
        $perPage = max(1, min(100, (int) $request->query('per_page', 15)));
        $searchBody = request()->input('body');

        $messages = Message::query()
            ->where('channel_id', (string) $channel->getKey())
            ->orderBy('created_at', 'desc')->withTrashed()
            ->when($searchBody, function ($query, $searchBody) {

             // Only applies the filter if ?body=... is actually provided in the URL

            return $query->where('body', 'like', '%' . $searchBody . '%');

            })
            ->paginate($perPage, ['*'], 'page', $page);

        return ResponseFacade::success('Messages retrieved successfully.', [
            'messages' => MessageResource::collection($messages->items()),
            'pagination' => [
                'current_page' => $messages->currentPage(),
                'per_page' => $messages->perPage(),
                'total' => $messages->total(),
                'last_page' => $messages->lastPage(),
                'has_more_pages' => $messages->hasMorePages(),
            ],
        ]);
    }

    public function store(SendMessageRequest $request, Company $company, Channel $channel): JsonResponse
    {
        $this->authorizer->authorizeChannel($company, $channel, $request->user());

      

        $message = Message::create([
            'channel_id' => (string) $channel->getKey(),
            'user_id' => (string) $request->user()->getKey(),
            'parent_id' => null,
            'body' => $request->validated('body'),
            'attachments' => [],
            'embeds' => [],
            'mentions' => array_values(array_unique($request->validated('mentions', []))),
            'is_important' => $request->boolean('is_important'),
            'poll_id' => $request->validated('poll_id')??null,
            'is_code' => $request->validated('is_code')??null,
        ]);

        if ($request->hasFile('attachment')) { 
         $this->attachments->store( $channel,$message, $request->file('attachment'));
         $message->refresh();
        }

        if ($request->filled('voice_note_id')) {
        try {
            app(VoiceNoteService::class)->attachToMessage(
                (string) $request->input('voice_note_id'),
                (string) $message->getKey(),
                $channel,                                  // the Channel model used in that method
                (string) $request->user()->getKey(),
            );
        } catch (\Throwable $e) {
            $message->forceDelete();                       // do not leave an empty message behind
            throw $e;
        }
    }

        $sentAt = $message->created_at ?? now();
        ChannelMember::query()
            ->where('channel_id', (string) $channel->getKey())
            ->whereNull('deleted_at')
            ->update(['is_recent' => true]);
        $channel->forceFill(['last_message_at' => $sentAt])->save();

        app(MessageNotifier::class)->notify($message, $channel);
        return ResponseFacade::success('Message sent successfully.', [
            'message' => new MessageResource($message),
        ], 201);
    }

    public function update(
        UpdateMessageRequest $request,
        Company $company,
        Channel $channel,
        Message $message,
    ): JsonResponse {
        $this->authorizer->authorizeChannel($company, $channel, $request->user());
        $this->authorizer->authorizeMessage($channel, $message);
        $authorizationError = $this->authorizer->authorizeMessageOwner($request->user(), $message);
        if ($authorizationError !== null) {
            return $authorizationError;
        }

        $message->body = $request->validated('body');
        $message->mentions = array_values(array_unique($request->validated('mentions', [])));
        $message->edited_at = now();
        $message->save();

        return ResponseFacade::success('Message updated successfully.', [
            'message' => new MessageResource($message),
        ]);
    }

    public function destroy(
        Request $request,
        Company $company,
        Channel $channel,
        Message $message,
    ): JsonResponse {
        $this->authorizer->authorizeChannel($company, $channel, $request->user());
        $this->authorizer->authorizeMessage($channel, $message);
        $authorizationError = $this->authorizer->authorizeMessageOwner($request->user(), $message);
        if ($authorizationError !== null) {
            return $authorizationError;
        }

        $message->delete();

        app(\App\Services\VoiceNoteService::class)->deleteForMessage((string) $message->getKey());
        return ResponseFacade::success('Message deleted successfully.', [
            'message' => new MessageResource($message),
        ]);
    }
}
