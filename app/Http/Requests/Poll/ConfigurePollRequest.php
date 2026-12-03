<?php

declare(strict_types=1);

namespace App\Http\Requests\Poll;

use App\Models\PollModels\Poll;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * Phase 2: Configure
 */
class ConfigurePollRequest extends FormRequest
{
    public function authorize(): bool
    {
        //return $this->user() !== null;
        return true;
    }

    public function rules(): array
    {
        return [
            'audience_responses' => ['required', 'string', Rule::in([
                Poll::RESPONSES_PUBLIC,
                Poll::RESPONSES_ANONYMOUS,
            ])],
            'results_visibility' => ['required', 'string', Rule::in([
                Poll::VISIBILITY_OWNER,
                Poll::VISIBILITY_AFTER_CLOSE,
                Poll::VISIBILITY_REALTIME,
            ])],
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
