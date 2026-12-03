<?php

declare(strict_types=1);

namespace App\Http\Requests\Poll;

use App\Models\PollModels\Poll;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Carbon\Carbon;


/**
 * Phase 1: Create (title, description, questions)
 * Used for both POST (create) and PUT (update) of the poll content.
 */
class StorePollRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $isCreate = $this->isMethod('POST');

        return [
            //'channel_id'  => [$isCreate ? 'required' : 'prohibited', 'string', 'max:64'],
            'title'       => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],

            'questions'                      => ['required', 'array', 'min:1', 'max:20'],
            'questions.*.id'                 => ['nullable', 'string', 'max:64'],
            'questions.*.type'               => ['required', 'string', Rule::in(Poll::QUESTION_TYPES)],
            'questions.*.text'               => ['required', 'string', 'max:500'],
            'questions.*.required'           => ['sometimes', 'boolean'],

            // choice
            'questions.*.multiple_select'    => ['sometimes', 'boolean'],
            'questions.*.options'            => ['required_if:questions.*.type,' . Poll::TYPE_CHOICE, 'array', 'min:2', 'max:10'],
            'questions.*.options.*'          => ['required', 'string', 'max:255'],

            // rating (1-5 or 1-10)
            'questions.*.rating_scale'       => ['required_if:questions.*.type,' . Poll::TYPE_RATING, 'integer', Rule::in([5, 10])],

            'audience_responses' => ['required', 'string', Rule::in([
                Poll::RESPONSES_PUBLIC,
                Poll::RESPONSES_ANONYMOUS,
            ])],
            'results_visibility' => ['required', 'string', Rule::in([
                Poll::VISIBILITY_OWNER,
                Poll::VISIBILITY_AFTER_CLOSE,
                Poll::VISIBILITY_REALTIME,
            ])],

            'start_now'         => ['required', 'boolean'],
            'schedule_start'    => ['required', 'boolean'],
            'start_at'          => ['required_if:schedule_start,true', 'nullable', 'date'],

            'schedule_close'    => ['required', 'boolean'],
            'close_at'          => ['required_if:schedule_close,true', 'nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required'                   => 'This is a required field',
            'questions.*.text.required'        => 'This is a required field',
            'questions.*.options.min'          => 'A choice question needs at least 2 options',
            //'questions.*.options.*.distinct'   => 'Options must be unique',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            $startNow       = $this->boolean('start_now');
            $scheduleStart  = $this->boolean('schedule_start');
            $scheduleClose  = $this->boolean('schedule_close');

            if ($startNow && $scheduleStart) {
                $v->errors()->add('start_now', 'Choose either "Start this poll now" or "Schedule poll to start", not both.');
                return;
            }

            if (! $startNow && ! $scheduleStart) {
                $v->errors()->add('start_now', 'Choose when the poll should start.');
                return;
            }

           // $tz  = $this->input('timezone');
            $tz='Asia/Karachi';
            $now = Carbon::now('UTC');

            $start = $scheduleStart ? Carbon::parse($this->input('start_at'), $tz)->utc() : $now;

            if ($scheduleStart && $start->lte($now)) {
                $v->errors()->add('start_at', 'Start time must be in the future.');
            }

            if ($scheduleClose) {
                $close = Carbon::parse($this->input('close_at'), $tz)->utc();

                if ($close->lte($start)) {
                    $v->errors()->add('close_at', 'Close time must be after the start time.');
                }
            }
        });
    }

    /**
     * Normalised, UTC-based values for the service layer.
     */
    public function scheduleData(): array
    {
        //$tz = $this->input('timezone');
        $tz='Asia/Karachi';

        return [
            'start_now' => $this->boolean('start_now'),
            'start_at'  => $this->boolean('schedule_start')
                ? Carbon::parse($this->input('start_at'), $tz)->utc()
                : null,
            'close_at'  => $this->boolean('schedule_close')
                ? Carbon::parse($this->input('close_at'), $tz)->utc()
                : null,
        ];
    }


    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'Validation failed',
            'errors'  => $validator->errors(),
        ], 400));
    }
}
