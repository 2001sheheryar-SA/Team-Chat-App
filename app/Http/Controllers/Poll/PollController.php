<?php

declare(strict_types=1);

namespace App\Http\Controllers\Poll;

use App\Exceptions\PollException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Poll\PollResultResource;
use App\Http\Requests\Poll\StorePollRequest;
use App\Http\Resources\Poll\PollQuestionResource;
use App\Http\Resources\Poll\PollResource;
use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\PollModels\Poll;
use App\Services\Poll\PollAnswerService;
use App\Services\Poll\PollService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;
use Throwable;
use App\Models\ChannelMember;

class PollController extends Controller
{
    public function __construct(private readonly PollService $service)
    {
    }

    public function index(Request $request): JsonResponse

    {

        $validated = $request->validate(['channel_id' => 'required|string',]);
        $channel = Channel::find($validated['channel_id']);
        if( ! $channel)
        {
            return Response::error('Channel not found ',403);
        }
        $isMember = ChannelMember::query()
        ->where('channel_id', (string) $validated['channel_id'])
        ->where('joined_by', (string) $request->user()->getKey())
        ->whereNull('deleted_at')
        ->exists();

     if (! $isMember) {
      return ResponseFacade::error('You are not member of this channel.', 403);
     }  

        $page = max(1, (int) request('page', 1));
        $perPage = max(1, min(100, (int) request('per_page', 15)));
        $poll = Poll::where('channel_id', $validated['channel_id'])
        ->paginate($perPage, ['*'], 'page', $page);

               return Response::success('Polls retrieved successfully.', [
            'polls' => PollResource::collection($poll->items()),
            'pagination' => [
                'current_page' => $poll->currentPage(),
                'per_page' => $poll->perPage(),
                'total' => $poll->total(),
                'last_page' => $poll->lastPage(),
                'has_more_pages' => $poll->hasMorePages(),
            ],
        ]);
    }

    // public function show(Request $request, string $id): JsonResponse
    // {
    //     $poll = $this->service->findForCompany($id, $this->companyId($request));

    //     return Response::success('Poll Fetched ',[new PollResource($poll)],200);
    // }

    /** Phase 1: create */
    public function store(StorePollRequest $request,
    Channel $channel): JsonResponse
    {   
        
        return $this->guard(function () use ($request,$channel) {
            $poll = $this->service->createPoll(
                $request->validated(),
                $channel->company_id,
                (string) $request->user()->id,
                $channel->id
            );
            $this->service->configurePoll($poll, $request->validated());
            $this->service->schedulePoll($poll, $request->scheduleData());
           
            return Response::success('Poll Created ',['poll'=>new PollResource($poll)]);
        });
    }

    
    // public function update(StorePollRequest $request, Poll $poll): JsonResponse
    // {
    //     return $this->guard(function () use ($request, $poll) {
           
    //         if( $request->user()->id !== $poll->creator_id)
    //         { 
    //             return Response::error('Only the poll creator can do this. ',403);
    //         }

    //         return $this->ok(
    //             new PollResource($this->service->updatePoll($poll, $request->validated())),
    //             'Poll updated'
    //         );
    //     });
    // }



    public function cancel(Request $request, Poll $poll): JsonResponse
    {
        return $this->guard(function () use ($request, $poll) {
            if($request->user()->id !== $poll->creator_id)
            { 
                return Response::error('Only the poll creator can do this. ',403);
            }

            return  Response::success('Poll cancelled',[new PollResource($this->service->cancelPoll($poll))]);
        });
    }

     public function close(Request $request, Poll $poll): JsonResponse
    {
        return $this->guard(function () use ($request, $poll) {
            if($request->user()->id !== $poll->creator_id)
            { 
                return Response::error('Only the poll creator can do this. ',403);
            }

            return Response::success(
                'Poll Closed',
                [new PollResource($this->service->close($poll))],
            );
        });
    }


    public function storeAnswer(Request $request, PollAnswerService $service)
    {
    $validated = $request->validate([
        'poll_id'    => 'required|string',
        'channel_id' => 'required|string',
        'answers'    => 'required|array',
    ]);

    $user = $request->user();

    $poll = Poll::where('_id', $validated['poll_id'])
        ->where('channel_id', $validated['channel_id'])
        ->first();

    if (! $poll) {
        return Response::error('Poll not found', 404);
    }

    Gate::authorize('respond', $poll);

    $saved = $service->submit($poll, $validated['answers'], (string) $user->id, (string) $user->name);

    return Response::success('Answers submitted successfully.', ['data' => $saved], 201);
}


    public function get_result(Request $request)
    {
    // Validate the incoming request payload
    $validated = $request->validate([
        'poll_id'    => 'required|string',
        'channel_id' => 'required|string',
    ]);

    $poll = Poll::where('_id', $validated['poll_id'])
        ->where('channel_id', $validated['channel_id'])
        ->first();

    if (!$poll) {
        return Response::error('Poll not found', 404);
    }

     Gate::authorize('viewResults', $poll);

    $page = max(1, (int) request('page', 1));
    $perPage = max(1, min(100, (int) request('per_page', 15)));

     $poll = $poll->questions()
            ->paginate($perPage, ['*'], 'page', $page);

        return Response::success('Poll Result retrieved successfully.', [
            'result' => PollResultResource::collection($poll->items()),
            'pagination' => [
                'current_page' => $poll->currentPage(),
                'per_page' => $poll->perPage(),
                'total' => $poll->total(),
                'last_page' => $poll->lastPage(),
                'has_more_pages' => $poll->hasMorePages(),
            ],
        ]);



}




 public function get_questions(Request $request)
    {
    // Validate the incoming request payload
    $validated = $request->validate([
        'poll_id'    => 'required|string',
        
    ]);

    $poll = Poll::where('_id', $validated['poll_id'])
        ->first();

    if (!$poll) {
        return Response::error('Poll not found', 404);
    }

    Gate::authorize('respond', $poll);


    $page = max(1, (int) request('page', 1));
    $perPage = max(1, min(100, (int) request('per_page', 15)));

     $poll = $poll->questions()
            ->paginate($perPage, ['*'], 'page', $page);

        return Response::success('Poll Result retrieved successfully.', [
            'result' => PollQuestionResource::collection($poll->items()),
            'pagination' => [
                'current_page' => $poll->currentPage(),
                'per_page' => $poll->perPage(),
                'total' => $poll->total(),
                'last_page' => $poll->lastPage(),
                'has_more_pages' => $poll->hasMorePages(),
            ],
        ]);



}

    /* ----------------------------- helpers ----------------------------- */

    private function companyId(Request $request): string
    {
        // Adjust to however your app resolves the tenant.
        return (string) $request->user()->company_id;
    }


    private function guard(callable $callback): JsonResponse
    {
        try {
            return $callback();
        } catch (PollException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->getCode() ?: 409);
        } catch (Throwable $e) {
            if ($e instanceof \Illuminate\Http\Exceptions\HttpResponseException
                || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
                throw $e; // let Laravel render 403/404 etc.
            }

            Log::error('Poll API error', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            return response()->json(['success' => false, 'message' =>  'Something went wrong'], 500);
        }
    }
}
