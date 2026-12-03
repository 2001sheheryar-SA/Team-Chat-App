<?php

declare(strict_types=1);

namespace App\Models\PollModels;

use MongoDB\Laravel\Eloquent\Model;

/**
 * One document per question, linked to polls via poll_id (string of the poll _id).
 *
 *  open_ended : answer  = [ { answer, username } ]
 *  choice     : choices = [ { id, choice, votes, users[] } ]   (multiple_choice = bool)
 *  rating     : choices = [ { id, choice, votes, users[] } ]   1..rating_type, rating = true
 *
 * @property string      $poll_id
 * @property string      $company_id
 * @property int         $order
 * @property string      $type
 * @property string      $question
 * @property bool        $required
 * @property array|null  $choices
 * @property int|null    $rating_type
 * @property bool|null   $multiple_choice
 * @property mixed       $add_choice
 * @property array       $answer
 * @property bool        $rating
 */
class PollQuestion extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'poll_questions';

    protected $fillable = [
        'poll_id',
        // 'company_id',
        // 'channel_id',
        // 'order',
        'type',
        'total_votes',
        'question',
        'required',
        'options',
        'multiple_select',
        'rating_scale',
        // 'add_choice',
        'answers',
        'rating',
    ];

    protected $casts = [
        //'order'           => 'integer',
        'required'        => 'boolean',
       // 'choices'         => 'array',
        'rating_scale'     => 'integer',
        'multiple_select' => 'boolean',
        //'answer'          => 'array',
        'rating'          => 'boolean',
    ];
}
