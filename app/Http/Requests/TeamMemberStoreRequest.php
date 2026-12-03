<?php

namespace App\Http\Requests;

use App\Models\TeamMember;
use Illuminate\Foundation\Http\FormRequest;

class TeamMemberStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_ids' => ['required', 'min:1'],
          //  'role' => ['sometimes', 'required', 'string', 'in:'.implode(',', TeamMember::VALID_ROLES)],
        ];
    }
}
