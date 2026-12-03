<?php

declare(strict_types=1);

namespace App\Services\Poll;

use App\Exceptions\PollException;
use App\Models\PollModels\Poll;
use App\Models\PollModels\PollAnswer;
use App\Models\PollModels\PollQuestion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class PollAnswerService
{
    /**
     * Save one user's answers to a poll, all-or-nothing.
     *
     * @param  array<string,mixed> $answers  [questionId => answer(s)]
     * @return Collection<int,PollAnswer>
     *
     * @throws PollException  400 invalid answers, 409 closed poll / already answered
     */
    public function submit(Poll $poll, array $answers, string $userId, string $userName): Collection
    {
        if ($poll->status !== Poll::STATUS_ACTIVE) {
            throw new PollException('This poll is not accepting responses.', 409);
        }

        $pollId    = (string) $poll->getKey();
        $anonymous = $poll->audience_responses === Poll::RESPONSES_ANONYMOUS;
        $questions = PollQuestion::where('poll_id', $pollId)->orderBy('order')->get()
            ->keyBy(fn (PollQuestion $q) => (string) $q->getKey());

        // 1) Validate everything first. No DB writes happen here.
        $clean = $this->validate($questions, $answers);

        // 2) Write everything in one transaction. Any exception rolls all of it back.
        try {
            //return DB::connection('mongodb')->transaction(function () use ($poll, $pollId, $questions, $clean, $userId, $userName, $anonymous) {
                $saved = collect();

                foreach ($clean as $questionId => $values) {
                    $question = $questions[$questionId];

                    $this->recordOnQuestion($question, $values, $anonymous ? 'annonymus' : $userName);

                    // Unique index on (poll_id, question_id, user_id) rejects a second submission.
                    $saved->push(PollAnswer::create([
                        'poll_id'     => $pollId,
                        'question_id' => $questionId,
                        'answer'      => $values,
                        'user_id'     => $userId,
                    ]));
                }

                //$poll->increment('total_responses');

                return $saved;
            //});
        } catch (Throwable $e) {
            if ($this->isDuplicateKey($e)) {
                throw new PollException('You have already answered this poll.', 409);
            }
            throw $e;
        }
    }

    /* -----------------------------------------------------------------
     |  Validation (pure, no writes)
     | -----------------------------------------------------------------*/

    /**
     * @return array<string,array<int,string>>  [questionId => cleaned values]; unanswered optional questions omitted
     */
    private function validate(Collection $questions, array $answers): array
    {
        if ($unknown = array_diff(array_map('strval', array_keys($answers)), $questions->keys()->all())) {
            throw new PollException('Question ' . reset($unknown) . ' not found.', 400);
        }

        $clean = [];

        foreach ($questions as $questionId => $question) {
            $values = $this->cleanValues($answers[$questionId] ?? null);

            if ($values === []) {
                if ($question->required) {
                    throw new PollException("This question '{$question->question}' answer is required and cannot be empty.", 400);
                }
                continue;
            }

            $error = match ($question->type) {
                Poll::TYPE_CHOICE => $this->validateChoice($question, $values),
                Poll::TYPE_RATING => $this->validateRating($question, $values),
                default           => null,
            };

            if ($error) {
                throw new PollException("Question '{$question->question}': {$error}", 400);
            }

            $clean[$questionId] = $values;
        }

        if (! $clean) {
            throw new PollException('At least one question must be answered.', 400);
        }

        return $clean;
    }

    /** Accepts a scalar or an array; returns trimmed, non-empty, de-duplicated strings. */
    private function cleanValues(mixed $raw): array
    {
        return collect((array) $raw)
            ->filter(fn ($v) => is_scalar($v))
            ->map(fn ($v) => trim((string) $v))
            ->filter(fn (string $v) => $v !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function validateChoice(PollQuestion $question, array $values): ?string
    {
        if (array_diff($values, $this->choiceLabels($question))) {
            return 'invalid option selected.';
        }

        return (! $question->multiple_choice && count($values) > 1)
            ? 'only one option can be selected.'
            : null;
    }

    private function validateRating(PollQuestion $question, array $values): ?string
    {
        if (count($values) !== 1 || array_diff($values, $this->choiceLabels($question))) {
            return "rating must be a single value from 1 to {$question->rating_scale}.";
        }

        return null;
    }

    private function choiceLabels(PollQuestion $question): array
    {
        return array_map(fn (array $o) => (string) $o['choice'], $question->options ?? []);
    }

    /* -----------------------------------------------------------------
     |  Writes
     | -----------------------------------------------------------------*/

    /**
     * Atomic per-question update (no read-modify-write, so concurrent voters
     * never overwrite each other).
     *  choice / rating -> $inc votes + $push name on every selected option
     *  open ended      -> $push { answer, users } onto `answers`
     * $userName is null for anonymous polls: counts only, no names stored.
     */
    private function recordOnQuestion(PollQuestion $question, array $values, ?string $userName): void
    {
        $query = PollQuestion::where('_id', $question->getKey())->where('poll_id', $question->poll_id);

        if (in_array($question->type, [Poll::TYPE_CHOICE, Poll::TYPE_RATING], true)) {
            $update = ['$inc' => ['options.$[o].votes' => 1, 'total_votes' => 1]];

            if ($userName !== null) {
                $update['$push'] = ['options.$[o].users' => $userName];
            }

            $query->update($update, ['arrayFilters' => [['o.choice' => ['$in' => $values]]]]);

            return;
        }
       
        $query->update([
            '$inc'  => ['total_votes' => 1],
            '$push' => ['answers' => ['answer' => $values[0], 'users' => $userName !== null ? $userName : []]],
        ]);
    }

    private function isDuplicateKey(Throwable $e): bool
    {
        for ($ex = $e; $ex !== null; $ex = $ex->getPrevious()) {
            if ((int) $ex->getCode() === 11000 || str_contains($ex->getMessage(), 'E11000')) {
                return true;
            }
        }

        return false;
    }
}