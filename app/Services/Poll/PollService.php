<?php

declare(strict_types=1);

namespace App\Services\Poll;

use App\Exceptions\PollException;
use App\Jobs\PollJob;
use App\Models\Message;
use App\Models\PollModels\Poll;
use App\Models\PollModels\PollQuestion;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PollService
{
    /* -----------------------------------------------------------------
     |  Phase 1 – Create / update poll content
     | -----------------------------------------------------------------*/

    public function createPoll(array $data, string $companyId, string $senderId,string $channelid): Poll
    {   
        
       

        $poll = Poll::create([
            'company_id'  => $companyId,
            'channel_id'  => $channelid,
            'creator_id'   => $senderId,
            'title'       => trim($data['title']),
            'description' => isset($data['description']) ? trim($data['description']) : null,
          //  'questions'   => $this->normalizeQuestions($data['questions']),
            'status'      => Poll::STATUS_DRAFT,
        ]);

        $this->addQuestions($data['questions'],$poll->id);

        // Message::create([
        //     'channel_id' => $channelid,
        //     'user_id' => $senderId,
        //     'parent_id' => null,
        //     'body' =>  trim($data['title']),
        //     'poll_id' => $poll->id,
        //     'attachments' => "No",
        //     'embeds' => [],
        // ]);

        return $poll;
    }

    public function updatePoll(Poll $poll, array $data): Poll
    {
        $this->assertEditable($poll);

        $poll->fill([
            'title'       => trim($data['title']),
            'description' => isset($data['description']) ? trim($data['description']) : null,
            'questions'   => $this->normalizeQuestions($data['questions'], $poll->questions ?? []),
        ]);

        // Content changed after scheduling => jobs are now stale. Force re-schedule.
        if ($poll->status === Poll::STATUS_SCHEDULED) {
            $this->invalidateSchedule($poll);
        }

        $poll->save();

        return $poll->refresh();
    }

    /* -----------------------------------------------------------------
     |  Phase 2 – Configure
     | -----------------------------------------------------------------*/

    public function configurePoll(Poll $poll, array $data): Poll
    {
        $this->assertEditable($poll);

        $poll->fill([
            'audience_responses' => $data['audience_responses'],
            'results_visibility' => $data['results_visibility'],
        ]);

        if ($poll->status === Poll::STATUS_DRAFT) {
            $poll->status = Poll::STATUS_CONFIGURED;
        } elseif ($poll->status === Poll::STATUS_SCHEDULED) {
            $this->invalidateSchedule($poll);
        }

        $poll->save();

        return $poll->refresh();
    }

    /* -----------------------------------------------------------------
     |  Phase 3 – Schedule (dispatches queued jobs)
     | -----------------------------------------------------------------*/

    /**
     * @param array{start_now:bool,start_at:?Carbon,close_at:?Carbon} $data  (times already in UTC)
     */
    public function schedulePoll(Poll $poll, array $data): Poll
    {
        $this->assertEditable($poll);

        if (empty($poll->audience_responses) || empty($poll->results_visibility)) {
            throw PollException::notConfigured();
        }

        // New token invalidates any jobs queued by a previous schedule call.
        $token = (string) Str::uuid();

        $poll->fill([
            'start_now'      => $data['start_now'],
            'start_at'       => $data['start_now'] ? Carbon::now('UTC') : $data['start_at'],
            'close_at'       => $data['close_at'],
            'status'         => Poll::STATUS_SCHEDULED,
            'schedule_token' => $token,
        ])->save();

        $this->dispatchJobs($poll, $token);

        return $poll->refresh();
    }


    public function close(Poll $poll): Poll
    {
        $poll->update([
            'status'         => Poll::STATUS_CLOSED,
            'closed_at' => now(),
        ]);

        return $poll->refresh();
    }

    public function cancelPoll(Poll $poll): Poll
    {
        if (! in_array($poll->status, [...Poll::EDITABLE_STATUSES, Poll::STATUS_ACTIVE], true)) {
            throw PollException::invalidTransition($poll->status, Poll::STATUS_CANCELLED);
        }

        $this->invalidateSchedule($poll);
        $poll->status = Poll::STATUS_CANCELLED;
        $poll->save();

        return $poll->refresh();
    }

    /* -----------------------------------------------------------------
     |  State transitions (called by PollJob – atomic & idempotent)
     | -----------------------------------------------------------------*/

    /**
     * scheduled -> active. Returns false if the job is stale / already run.
     */
    public function startPoll(string $pollId, string $token): bool
    {
        $updated = Poll::where('_id', $pollId)
            ->where('status', Poll::STATUS_SCHEDULED)
            ->where('schedule_token', $token)
            ->update([
                'status'     => Poll::STATUS_ACTIVE,
                'started_at' => Carbon::now('UTC'),
            ]);

        return $updated === 1;
    }

    /**
     * active (or scheduled, if start was skipped) -> closed.
     */
    public function closePoll(string $pollId, string $token): bool
    {
        $updated = Poll::where('_id', $pollId)
            ->whereIn('status', [Poll::STATUS_ACTIVE, Poll::STATUS_SCHEDULED])
            ->where('schedule_token', $token)
            ->update([
                'status'    => Poll::STATUS_CLOSED,
                'closed_at' => Carbon::now('UTC'),
            ]);

        return $updated === 1;
    }

    /* -----------------------------------------------------------------
     |  Queries
     | -----------------------------------------------------------------*/

    public function findForCompany(string $id, string $companyId): Poll
    {
        return Poll::where('company_id', $companyId)->findOrFail($id);
    }

    public function listPolls(string $companyId, array $filters = []): LengthAwarePaginator
    {
        $query = Poll::where('company_id', $companyId);

        foreach (['channel_id', 'sender_id', 'status'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        return $query->orderBy('created_at', 'desc')
            ->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    /* -----------------------------------------------------------------
     |  Internals
     | -----------------------------------------------------------------*/

    private function dispatchJobs(Poll $poll, string $token): void
    {
        $pollId = (string) $poll->getKey();
        $now    = Carbon::now('UTC');

        // START job
        $startJob = PollJob::start($pollId, $token);
        if ($poll->start_now || $poll->start_at->lte($now)) {
            dispatch($startJob);
        } else {
            dispatch($startJob->delay($poll->start_at));
        }

        // CLOSE job (optional)
        if ($poll->close_at) {
            dispatch(PollJob::close($pollId, $token)->delay($poll->close_at));
        }

        Log::info('Poll jobs dispatched', [
            'poll_id'  => $pollId,
            'start_at' => $poll->start_at?->toIso8601String(),
            'close_at' => $poll->close_at?->toIso8601String(),
        ]);
    }

    /**
     * Rotating the token turns already-queued jobs into no-ops.
     */
    private function invalidateSchedule(Poll $poll): void
    {
        $poll->schedule_token = null;
        $poll->start_at       = null;
        $poll->close_at       = null;
        $poll->start_now      = false;
        $poll->status         = Poll::STATUS_CONFIGURED;
    }

    private function assertEditable(Poll $poll): void
    {
        if (! $poll->isEditable()) {
            throw PollException::notEditable($poll->status);
        }
    }

    /**
     * Assign stable ids and strip fields not relevant to the question type.
     */
    private function normalizeQuestions(array $questions, array $existing = []): array
    {
        $existingIds = array_column($existing, 'id');

        return array_values(array_map(function (array $q, int $index) use ($existingIds) {
            $id = (! empty($q['id']) && in_array($q['id'], $existingIds, true))
                ? $q['id']
                : (string) Str::uuid();

            $base = [
                'id'       => $id,
                'order'    => $index + 1,
                'type'     => $q['type'],
                'text'     => trim($q['text']),
                'required' => (bool) ($q['required'] ?? true),
            ];

            return match ($q['type']) {
                Poll::TYPE_CHOICE => $base + [
                    'multiple_select' => (bool) ($q['multiple_select'] ?? false),
                    'options'         => array_map(
                        fn (string $text, int $i) => ['id' => $i + 1, 'choice' => trim($text),'votes'=>0,"users"=>[]],
                        $q['options'],
                        array_keys($q['options'])
                    ),
                ],
                Poll::TYPE_RATING => $base + [
                    'rating_scale' => (int) $q['rating_scale'],
                    'options'      => range(1, (int) $q['rating_scale']),
                ],
                default => $base,
            };
        }, $questions, array_keys($questions)));
    }


    private function addQuestions(array $questions, string $pollid ): void
    {
        ///$existingIds = array_column($existing, 'id');
        //print_r($questions);exit();
        $formattedQuestions = [];
        foreach($questions as $q ){
            $base = [
                // 'id'       => 0,
                // 'order'    => 0,
                'poll_id'     => $pollid,
                'type'     => $q['type'],
                'question'     => trim($q['text']),
                'total_votes'     => 0,
                'required' => (bool) ($q['required'] ?? true),
            ];

            $formattedQuestions[]= match ($q['type']) {
                Poll::TYPE_CHOICE => $base + [
                    'multiple_select' => (bool) ($q['multiple_select'] ?? false),
                    'options'         => array_map(
                        fn (string $text, int $i) => ['choice' => trim($text),'votes'=>0,"users"=>[]],
                        $q['options'],
                        array_keys($q['options'])
                    ),
                ],
                Poll::TYPE_RATING => $base + [
                    'rating_scale' => (int) $q['rating_scale'],
                   // 'options'      => range(1, (int) $q['rating_scale']),
                    'options'      => array_map(
                                            fn (int $value, int $i) => [
                                                //'id'     => $i + 1, 
                                                'choice' => (string) $value, 
                                                'votes'  => 0, 
                                                'users'  => []
                                            ],
                                            range(1, (int) $q['rating_scale']),
                                            array_keys(range(1, (int) $q['rating_scale'])))
                ],
                default => $base+ ['answers'=>[]],
            };
            //PollQuestion::create([$formattedQuestions]);exit();
            //print_r($formattedQuestions);

        }

        foreach ($formattedQuestions as $questionData) 
        {
            PollQuestion::create($questionData);
        }
        //exit();
        
    }
    
}
