<?php

declare(strict_types=1);

namespace App\Models\PollModels;

use MongoDB\Laravel\Eloquent\Model;

/**
 * One aggregate document per poll. Written ONLY through atomic
 * $inc / $push updates (see PollResponseService), never read-modify-write.
 *
 * results shape (keyed by question id):
 *
 *  choice      : results.{qid}.options.{optionId}.{count, users[]}
 *  rating      : results.{qid}.ratings.{value}.{count, users[]}
 *  open_ended  : results.{qid}.answers[] = { answer, username }
 *
 * @property string $poll_id
 * @property string $company_id
 * @property int    $total_responses
 * @property array  $results
 */
class PollAnswer extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'poll_answers';

    protected $fillable = [
        'poll_id',
        'question_id',
        'answer',
        'user_id',
    ];

    protected $casts = [];
}
