<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LinkPreviewRequest;
use App\Http\Requests\MessageReactionRequest;
use App\Http\Requests\ForwardMessageRequest;
use App\Http\Requests\SendMessageRequest;
use App\Http\Requests\UpdateMessageRequest;
use App\Http\Requests\UpdateReadPositionRequest;
use App\Http\Resources\AttachmentResource;
use App\Http\Resources\MessageResource;
use App\Http\Resources\PinnedMessageResource;
use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\ChannelReadPosition;
use App\Models\Company;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\MessageForward;
use App\Models\MessageReaction;
use App\Models\PinnedMessage;
use App\Models\SavedMessage;
use App\Models\Team;
use App\Services\MessageAttachmentService;
use App\Services\TeamService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

use Illuminate\Support\Facades\Response as ResponseFacade;
use Illuminate\Support\Facades\Storage;
use MongoDB\BSON\ObjectId;
use Illuminate\Http\Request;
use App\Services\MessageNotifier;
use App\Services\VoiceNoteService;
use App\Models\VoiceNote;
class ChannelMessageController extends Controller
{
    public function __construct(private MessageAttachmentService $attachments,) {}

    public function index(Company $company, Team $team, Channel $channel): JsonResponse
    {
        $this->authorizeChannel($company, $team, $channel);
        $userId = (string) request()->user()->getKey();

        // $limit = min(max((int) request()->integer('limit', 20), 1), 100);
        // $query = Message::query()->where('channel_id', (string) $channel->getKey())->whereNull('parent_id')->withTrashed()->orderBy('_id', 'desc');

        // if (request()->filled('before')) {
        //     $query->where('_id', '<', new ObjectId((string) request()->query('before')));
        // }

        // $messages = $query->limit($limit + 1)->get();
        // $hasMore = $messages->count() > $limit;
        // $messages = $messages->take($limit)->reverse()->values();
        // $nextCursor = $messages->last() ? (string) $messages->last()->getKey() : null;

        // return ResponseFacade::success('Messages retrieved successfully.', ['messages' => MessageResource::collection($messages)], 200, [
        //     'has_more' => $hasMore,
        //     'next_cursor' => $hasMore ? $nextCursor : null,
        // ]);


        $page = max(1, (int) request('page', 1));
        $perPage = max(1, min(100, (int) request('per_page', 15)));
        $searchBody = request()->input('body');

        $messages = Message::query()
            ->where('channel_id', (string) $channel->getKey())
            ->where(function ($query) use ($userId) {
                $query->whereNull('is_forwarded')
                    ->orWhere('is_forwarded', false)
                    ->orWhere('forwarded_by', $userId)
                    ->orWhere('recipient_user_ids', $userId);
            })->when($searchBody, function ($query, $searchBody) {
             // Only applies the filter if ?body=... is actually provided in the URL
            return $query->where('body', 'like', '%' . $searchBody . '%');
            })
            ->when($searchBody, function ($query, $searchBody) {

             // Only applies the filter if ?body=... is actually provided in the URL

            return $query->where('body', 'like', '%' . $searchBody . '%');

            })
            ->orderBy('created_at', 'desc')->withTrashed()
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

    public function store(SendMessageRequest $request, Company $company, Team $team, Channel $channel): JsonResponse
    {
        $this->sendmessage($company, $team, $channel);
       

        $message = Message::create([
            'channel_id' => (string) $channel->getKey(),
            'user_id' => (string) $request->user()->getKey(),
            'parent_id' => null,
            'body' =>!empty($request->validated('body'))?$this->formatBody($request->validated('body')):null,
            'attachments' => "No",
            'embeds' => [],
            'mentions' => array_values(array_unique($request->validated('mentions', []))),
            'is_important' => $request->boolean('is_important'),
            'poll_id' => $request->validated('poll_id')??null,
            'is_code' => $request->validated('is_code') ?? null,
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
         app(MessageNotifier::class)->notify($message, $channel);

        return ResponseFacade::success('Message sent successfully.', ['message' => new MessageResource($message)], 201);
    }

    public function forward(
        ForwardMessageRequest $request,
        Company $company,
        Team $team,
        Channel $channel,
        Message $message
    ): JsonResponse {
        $this->authorizeMessage($company, $team, $channel, $message);

        $recipientIds = array_values(array_unique(array_map('strval', $request->validated('user_ids'))));
        $memberIds = ChannelMember::query()
            ->where('channel_id', (string) $channel->getKey())
            ->whereNull('deleted_at')
            ->whereIn('joined_by', $recipientIds)
            ->pluck('joined_by')
            ->map(static fn ($userId): string => (string) $userId)
            ->all();

        if (count($memberIds) !== count($recipientIds)) {
            return ResponseFacade::error('One or more users are not active members of this channel.', 400);
        }

        foreach ($recipientIds as $recipientId) {
            MessageForward::firstOrCreate([
                'message_id' => (string) $message->getKey(),
                'channel_id' => (string) $channel->getKey(),
                'forwarded_by' => (string) $request->user()->getKey(),
                'recipient_user_id' => $recipientId,
            ]);
        }

        $forwardedCopy = Message::query()->firstOrNew([
            'forwarded_from_message_id' => (string) $message->getKey(),
            'forwarded_by' => (string) $request->user()->getKey(),
            'is_forwarded' => true,
        ]);

        $forwardedCopy->fill([
            'channel_id' => (string) $channel->getKey(),
            'user_id' => (string) $request->user()->getKey(),
            'parent_id' => null,
            'body' => $message->body,
            'attachments' => $message->attachments,
            'embeds' => $message->embeds ?? [],
            'mentions' => $message->mentions ?? [],
            'is_important' => (bool) ($message->is_important ?? false),
            'recipient_user_ids' => array_values(array_unique(array_merge(
                $forwardedCopy->recipient_user_ids ?? [],
                $recipientIds
            ))),
        ]);
        $forwardedCopy->save();

        return ResponseFacade::success('Message forwarded successfully.', [
            'message_id' => (string) $message->getKey(),
            'forwarded_message_id' => (string) $forwardedCopy->getKey(),
            'recipient_user_ids' => $recipientIds,
            'forwarded_count' => count($recipientIds),
        ], 201);
    }

    public function update(UpdateMessageRequest $request, Company $company, Team $team, Channel $channel, Message $message): JsonResponse
    {
        $this->authorizeChannel($company, $team, $channel);
        Gate::authorize('update', [$message, $channel]);

        $message->body = $request->validated('body');
        $message->mentions = array_values(array_unique($request->validated('mentions', [])));
        $message->edited_at = now();
        $message->save();

        return ResponseFacade::success('Message updated successfully.', ['message' => new MessageResource($message)]);
    }

    public function destroy(Company $company, Team $team, Channel $channel, Message $message): JsonResponse
    {
        $this->authorizeChannel($company, $team, $channel);
        Gate::authorize('delete', [$message, $channel]);
        $message->delete();

        app(\App\Services\VoiceNoteService::class)->deleteForMessage((string) $message->getKey());
        return ResponseFacade::success('Message deleted successfully.', ['message' => new MessageResource($message->fresh())]);
    }

    public function replies(Company $company, ?Team $team, Channel $channel, Message $message): JsonResponse
    {
        $this->authorizeMessage($company, $team, $channel, $message);
        //$messages = Message::query()->where('channel_id', (string) $channel->getKey())->where('parent_id', (string) $message->getKey())->withTrashed()->orderBy('_id', 'asc')->get();
         $page = max(1, (int) request('page', 1));
         $perPage = max(1, min(100, (int) request('per_page', 15)));
         $messages = $message->replies()->paginate($perPage, ['*'], 'page', $page);;
         
         

        return ResponseFacade::success('Replies retrieved successfully.', [
            "message"=>new MessageResource($message),
            'replies' => MessageResource::collection($messages),
             'pagination' => [
                'current_page' => $messages->currentPage(),
                'per_page' => $messages->perPage(),
                'total replies' => $messages->total(),
                'last_page' => $messages->lastPage(),
                'has_more_pages' => $messages->hasMorePages(),
            ],
            ]);
    }

    public function storeReply(SendMessageRequest $request, Company $company, ?Team $team, Channel $channel, Message $message): JsonResponse
    {
        $this->authorizeMessage($company, $team, $channel, $message);
        $this->sendmessage($company, $team, $channel);
        if ($message->parent_id) {
            return ResponseFacade::error('Replies cannot be nested beneath another reply.', 400);
        }

        $reply = Message::create([
            'channel_id' => (string) $channel->getKey(),
            'user_id' => (string) $request->user()->getKey(),
            'parent_id' => (string) $message->getKey(),
            // 'body' => $request->validated('body'),
            'body' => ! empty($request->validated('body')) ? $this->formatBody($request->validated('body')) : null,
            'attachments' => "No",
            'embeds' => [],
            'mentions' => array_values(array_unique($request->validated('mentions', []))),
            'is_important' => $request->boolean('is_important'),
            'poll_id' => $request->validated('poll_id')??null,
        ]);
        // $reply->attachments = collect($request->file('attachments', []))->map(fn ($file) => $this->attachments->store($channel,$reply, $file))->values()->all();
        // $reply->save();

        if ($request->hasFile('attachment')) {
         $this->attachments->store( $channel,$reply, $request->file('attachment'));
         $message->refresh();
        }

        if ($request->filled('voice_note_id')) {
         try {
            app(VoiceNoteService::class)->attachToMessage(
                (string) $request->input('voice_note_id'),
                (string) $reply->getKey(),
                $channel,
                (string) $request->user()->getKey(),
            );
         } catch (\Throwable $e) {
            $reply->forceDelete();
            throw $e;
         }
        } 
        app(MessageNotifier::class)->notify($reply, $channel, $message);
        return ResponseFacade::success('Reply sent successfully.', ['message' => new MessageResource($reply)], 201);
    }

    public function react(MessageReactionRequest $request, Company $company, Team $team, Channel $channel, Message $message): JsonResponse
    {
        $this->authorizeMessage($company, $team, $channel, $message);
        $emoji = $request->validated('emoji');
        if ($emoji === '' || mb_strlen($emoji) > 32) {
            return ResponseFacade::error('A valid emoji is required.', 400);
        }

        MessageReaction::firstOrCreate([
            'message_id' => (string) $message->getKey(),
            'user_id' => (string) request()->user()->getKey(),
            'emoji' => $emoji,
        ]);

        return ResponseFacade::success('Reaction added successfully.');
    }

    public function removeReaction(Company $company, Team $team, Channel $channel, Message $message, string $emoji): JsonResponse
    {
        $this->authorizeMessage($company, $team, $channel, $message);
        MessageReaction::query()->where('message_id', (string) $message->getKey())->where('user_id', (string) request()->user()->getKey())->where('emoji', urldecode($emoji))->delete();

        return ResponseFacade::success('Reaction removed successfully.');
    }

    public function pin(Company $company, ?Team $team, Channel $channel, Message $message): JsonResponse
    {
        $this->authorizeMessage($company, $team, $channel, $message);
        PinnedMessage::firstOrCreate(['channel_id' => (string) $channel->getKey(), 'message_id' => (string) $message->getKey()], ['user_id' => (string) request()->user()->getKey()]);

        return ResponseFacade::success('Message pinned successfully.', [], 201);
    }

    public function unpin(Company $company, ?Team $team, Channel $channel, Message $message): JsonResponse
    {
        $this->authorizeMessage($company, $team, $channel, $message);
        PinnedMessage::query()->where('channel_id', (string) $channel->getKey())->where('message_id', (string) $message->getKey())->delete();

        return ResponseFacade::success('Message unpinned successfully.');
    }

    public function save(Company $company, Team $team, Channel $channel, Message $message): JsonResponse
    {
        $this->authorizeMessage($company, $team, $channel, $message);
        SavedMessage::firstOrCreate(['message_id' => (string) $message->getKey(), 'user_id' => (string) request()->user()->getKey()]);

        return ResponseFacade::success('Message saved successfully.', [], 201);
    }

    public function unsave(Company $company, Team $team, Channel $channel, Message $message): JsonResponse
    {
        $this->authorizeMessage($company, $team, $channel, $message);
        SavedMessage::query()->where('message_id', (string) $message->getKey())->where('user_id', (string) request()->user()->getKey())->delete();

        return ResponseFacade::success('Message unsaved successfully.');
    }

    public function unreadCount(Company $company, Team $team, Channel $channel): JsonResponse
    {
        $this->authorizeChannel($company, $team, $channel);
        $position = ChannelReadPosition::query()->where('channel_id', (string) $channel->getKey())->where('user_id', (string) request()->user()->getKey())->first();
        $query = Message::query()->where('channel_id', (string) $channel->getKey());
        if ($position?->read_at) {
            $query->where('created_at', '>', $position->read_at);
        }

        return ResponseFacade::success('Unread count retrieved successfully.', ['unread_count' => $query->count()]);
    }

    public function updateReadPosition(UpdateReadPositionRequest $request, Company $company, Team $team, Channel $channel): JsonResponse
    {
        $this->authorizeChannel($company, $team, $channel);
        $message = Message::withTrashed()->findOrFail($request->validated('last_read_message_id'));
        if ((string) $message->channel_id !== (string) $channel->getKey()) {
            abort(ResponseFacade::error('The message does not belong to this channel.', 404));
        }
        $position = ChannelReadPosition::query()->where('channel_id', (string) $channel->getKey())->where('user_id', (string) $request->user()->getKey())->first() ?: new ChannelReadPosition;
        $position->fill(['channel_id' => (string) $channel->getKey(), 'user_id' => (string) $request->user()->getKey(), 'last_read_message_id' => (string) $message->getKey(), 'read_at' => now()]);
        $position->save();

        return ResponseFacade::success('Read position updated successfully.');
    }

    public function attachment(Company $company, ?Team $team, Channel $channel, Message $message, string $attachment)
    {
        $this->authorizeMessage($company, $team, $channel, $message);
        $item = MessageAttachment::where('_id', $attachment)
          ->where('message_id', (string) $message->getKey())
          ->firstOrFail();

        abort_unless(Storage::disk('public')->exists($item->path), 404);
        

        return Storage::disk('public')->download($item->path, $item->name, [
            'Content-Type' => $item->mime_type ?: 'application/octet-stream',
        ]);
      
    }

    public function linkPreview(LinkPreviewRequest $request, Company $company, Team $team, Channel $channel): JsonResponse
    {
        $this->authorizeChannel($company, $team, $channel);

        $url = $request->validated('url');
        if (! $this->isSafePublicUrl($url)) {
            return ResponseFacade::error('The URL is not allowed.', 400);
        }

        try {
            $response = Http::timeout(5)->maxRedirects(3)->withOptions(['allow_redirects' => false])->get($url);
            for ($redirect = 0; $redirect < 3 && $response->redirect(); $redirect++) {
                $url = (string) $response->header('Location');
                if (! $url) {
                    break;
                }
                $url = $this->resolveRedirect($url, $request->validated('url'));
                if (! $this->isSafePublicUrl($url)) {
                    return ResponseFacade::error('The URL is not allowed.', 400);
                }
                $response = Http::timeout(5)->withOptions(['allow_redirects' => false])->get($url);
            }

            if (! $response->successful() || strlen($response->body()) > 2_000_000) {
                return ResponseFacade::error('Link preview could not be generated.', 400);
            }

            $html = substr($response->body(), 0, 2_000_000);

            return ResponseFacade::success('Link preview generated successfully.', ['embed' => [
                'type' => 'link',
                'url' => $url,
                'title' => $this->metaContent($html, ['og:title', 'twitter:title']) ?: $this->htmlTitle($html),
                'description' => $this->metaContent($html, ['og:description', 'twitter:description', 'description']),
                'site_name' => $this->metaContent($html, ['og:site_name']),
                'image_url' => $this->safeImageUrl($this->metaContent($html, ['og:image', 'twitter:image']), $url),
            ]]);
        } catch (\Throwable) {
            return ResponseFacade::error('Link preview could not be generated.', 400);
        }
    }

    private function isSafePublicUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (! isset($parts['scheme'], $parts['host']) || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true) || isset($parts['user'], $parts['pass'], $parts['fragment'])) {
            return false;
        }

        $host = strtolower(rtrim($parts['host'], '.'));
        if (in_array($host, ['localhost', 'localhost.localdomain'], true) || str_ends_with($host, '.localhost')) {
            return false;
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : gethostbynamel($host);
        if (! is_array($addresses) || $addresses === []) {
            return false;
        }

        foreach ($addresses as $address) {
            if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) && ! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
                return false;
            }
            if (str_contains($address, ':') && preg_match('/^(?:fc00|fd00|fe80|ff00):/i', $address)) {
                return false;
            }
        }

        return true;
    }

    private function resolveRedirect(string $location, string $baseUrl): string
    {
        return filter_var($location, FILTER_VALIDATE_URL) ? $location : rtrim($baseUrl, '/').'/'.ltrim($location, '/');
    }

    private function metaContent(string $html, array $names): ?string
    {
        foreach ($names as $name) {
            $escaped = preg_quote($name, '/');
            if (preg_match('/<meta[^>]+(?:property|name=["\']?)[="\']*'.$escaped.'["\'][^>]+content=["\']([^"\']{0,500})["\'][^>]*>/i', $html, $matches)) {
                return trim(html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: null;
            }
        }

        return null;
    }

    private function htmlTitle(string $html): ?string
    {
        return preg_match('/<title[^>]*>([^<]{0,500})<\/title>/i', $html, $matches)
            ? trim(html_entity_decode(strip_tags($matches[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: null
            : null;
    }

    private function safeImageUrl(?string $url, string $baseUrl): ?string
    {
        if (! $url) {
            return null;
        }
        $url = filter_var($url, FILTER_VALIDATE_URL) ? $url : $this->resolveRedirect($url, $baseUrl);

        return $this->isSafePublicUrl($url) ? $url : null;
    }

    private function authorizeChannel(Company $company, ?Team $team, Channel $channel): void
    {   
        if($channel->type === 'direct'){
        abort_unless((string) $channel->company_id === (string) $company->getKey(), ResponseFacade::error('The channel does not belong to this company.', 404));
        }else{
        abort_unless((string) $channel->team_id === (string) $team->getKey(), ResponseFacade::error('The channel does not belong to this team.', 404));
        abort_unless((string) $team->company_id === (string) $company->getKey(), ResponseFacade::error('The team does not belong to this company.', 404));
        }
        //Gate::authorize('view', $channel);
      
       Gate::authorize('viewmessage', $channel);
       
    }

    private function authorizeMessage(Company $company, ?Team $team, Channel $channel, Message $message): void
    {
        $this->authorizeChannel($company, $team, $channel);
        abort_unless((string) $message->channel_id === (string) $channel->getKey(), ResponseFacade::error('The message does not belong to this channel.', 404));
        Gate::authorize('view', [$message, $channel]);
    }


    public function pinmessages(Company $company, ?Team $team, Channel $channel, Message $message): JsonResponse
    {
        $this->authorizeMessage($company, $team, $channel, $message);

        $query = PinnedMessage::where('channel_id',  $channel->id);

        // Filter by user_id if provided, otherwise you can fallback to auth()->id()
        
        $query->where('user_id', request()->user()->id);
       

        // Fetch pinned messages and eager load the related message content
        $pinnedMessages = $query->paginate();
       
          return ResponseFacade::success('Pinned Messages retrieved successfully.', [
          //  "message"=>new MessageResource($message),
            'pinned-messages' => PinnedMessageResource::collection($pinnedMessages),
             'pagination' => [
                'current_page' => $pinnedMessages->currentPage(),
                'per_page' => $pinnedMessages->perPage(),
                'total ' => $pinnedMessages->total(),
                'last_page' => $pinnedMessages->lastPage(),
                'has_more_pages' => $pinnedMessages->hasMorePages(),
            ],
            ]);
    }


    public function show(Company $company, ?Team $team, Channel $channel,Message $message ): JsonResponse
    {
        $this->authorizeMessage($company, $team, $channel, $message);


        return ResponseFacade::success('Message retrieved successfully.', 
            ['message' => new MessageResource($message)],
        );
    }


    public function toggle(Request $request, Company $company, ?Team $team, Channel $channel,Message $message)
    {
        $this->authorizeMessage($company, $team, $channel, $message);
        $validated = $request->validate([
        'reaction' => 'required|string|max:16',
    ]);

    $emoji  = $validated['reaction'];
    $meta   = config("emojis.$emoji", []);  // note: see tip below if keys contain dots
    $userId = (string) $request->user()->getKey();

    $doc = $message->emojireactions
        ?? MessageReaction::firstOrCreate([
            'message_id' => (string) $message->getKey(),
            'reactions' =>[],
        ]);

    $reactions = $doc->reactions  ?? [];
   
    $index = null;
    foreach ($reactions as $i => $item) {
        if (($item['reaction']['data'] ?? null) === $emoji) {
            $index = $i;
            break;
             $index;
        }
    }

    if ($index === null) {
        $reactions[] = [
            'reaction' => [
                'data'     => $emoji,
                'category' => $meta['category'] ?? null,
                'aliases'  => $meta['aliases'] ?? [],
            ],
            'user_ids' => [$userId],
        ];
    } else {
        $userIds = array_map('strval', $reactions[$index]['user_ids'] ?? []);

        if (in_array($userId, $userIds, true)) {
            $userIds = array_values(array_diff($userIds, [$userId]));
        } else {
            $userIds[] = $userId;
        }

        if (empty($userIds)) {
            unset($reactions[$index]);
        } else {
            $reactions[$index]['user_ids'] = $userIds;
        }
    }
       
         $doc->reactions = array_values($reactions);
    $doc->save();

        


         return ResponseFacade::success('Message reaction created successfully.', 
            ['message-reaction' =>$doc ],
        );
    }


     private function sendmessage(Company $company, ?Team $team, Channel $channel): void
    {   
        if($channel->type === 'direct'){
        abort_unless((string) $channel->company_id === (string) $company->getKey(), ResponseFacade::error('The channel does not belong to this company.', 404));
        }else{
        abort_unless((string) $channel->team_id === (string) $team->getKey(), ResponseFacade::error('The channel does not belong to this team.', 404));
        abort_unless((string) $team->company_id === (string) $company->getKey(), ResponseFacade::error('The team does not belong to this company.', 404));
        }
        //Gate::authorize('view', $channel);
      
       Gate::authorize('sendMessage', $channel);
       
    }


     public function recent(Request $request): JsonResponse
    {
        $validate = $request->validate([
            'company_id'   => ['required'],
            'type'       => ['nullable', 'in:all,files,voice'],
        ]);

        $company = Company::find($validate['company_id']);
       

        if (! $company) {
            return ResponseFacade::error('Company not found', 404);
        }


        $page = max(1, (int) request('page', 1));
        $perPage = max(1, min(100, (int) request('per_page', 15)));
        $type = $validate['type'] ?? 'all';
        $userId = (string) $request->user()->getKey();
        $companyId = (string) $company->getKey();
        $need = $page * $perPage;

        $items = collect();
        $total = 0;


        if ($type !== 'voice') {
         $fileQuery = MessageAttachment::where('user_id', $userId)->where('company_id', $companyId);
         $total += (clone $fileQuery)->count();

         $fileQuery->orderBy('created_at', 'desc')->limit($need)->get()->each(function ($a) use ($items) {
            $items->push([
                'at'   => $a->created_at?->getTimestamp() ?? 0,
                'data' => array_merge((new AttachmentResource($a))->resolve(), ['type' => 'file']),
            ]);
         });
        }

        if ($type !== 'files') {
         $voiceQuery = VoiceNote::where('uploader_id', $userId)
            ->where('company_id', $companyId)
            ->where('status', VoiceNote::STATUS_ATTACHED);
         $total += (clone $voiceQuery)->count();

         $voiceQuery->orderBy('created_at', 'desc')->limit($need)->get()->each(function ($n) use ($items) {
            $items->push([
                'at'   => $n->created_at?->getTimestamp() ?? 0,
                'data' => array_merge(
                    (new \App\Http\Resources\VoiceNoteResource($n))->resolve(),
                    ['type' => 'voice']
                ),
            ]);
         });
        }

        $pageItems = $items->sortByDesc('at')->values()
        ->slice(($page - 1) * $perPage, $perPage)
        ->pluck('data')->values();

        // $files = MessageAttachment::where('user_id', $request->user()->id)
        //     ->where('company_id', $company->id)
        //     ->orderBy('created_at', 'desc')
        //     ->orderBy('_id', 'desc')
        //     ->paginate($perPage, ['*'], 'page', $page);
        return ResponseFacade::success('Files retrieved successfully.', [
            // 'files' => AttachmentResource::collection($files->items()),
            'files' => $pageItems,
            'pagination' => [
                // 'current_page' => $files->currentPage(),
                'current_page' => $page,
                // 'per_page' => $files->perPage(),
                'per_page' => $perPage,
                // 'total' => $files->total(),
                'total' => $total,
                // 'last_page' => $files->lastPage(),
                'last_page' => max(1, (int) ceil($total / $perPage)),
                // 'has_more_pages' => $files->hasMorePages(),
                'has_more_pages' => $page * $perPage < $total,
            ],
        ]);
    }

    private function formatBody(string $text): string

    {

        $lines = preg_split('/\r\n|\r|\n/', $text);

 

        return implode('', array_map(function (string $line): string {

            if (trim($line) === '') {

                return '<p><br></p>';

            }

 

            $escaped = htmlspecialchars(str_replace("\t", '    ', $line), ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');

 

            $escaped = preg_replace_callback(

                '/^ +/',

                fn (array $m) => str_repeat('&nbsp;', strlen($m[0])),

                $escaped

            );

 

            return "<p>{$escaped}</p>";

        }, $lines));

    }
}
