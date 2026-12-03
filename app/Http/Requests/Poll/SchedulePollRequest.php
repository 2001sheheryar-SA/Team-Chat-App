<?php

declare(strict_types=1);

namespace App\Http\Requests\Poll;

use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Phase 3: Schedule
 *
 * Dates are accepted as ISO-8601 strings. If the client sends no UTC offset,
 * `timezone` (IANA, e.g. Asia/Karachi) is used to interpret them.
 * Everything is converted to UTC before being stored.
 */
class SchedulePollRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            //'timezone'          => ['required', 'timezone:all'],

            'start_now'         => ['required', 'boolean'],

            'schedule_start'    => ['required', 'boolean'],
            'start_at'          => ['required_if:schedule_start,true', 'nullable', 'date'],

            'schedule_close'    => ['required', 'boolean'],
            'close_at'          => ['required_if:schedule_close,true', 'nullable', 'date'],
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
