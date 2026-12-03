<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TeamStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:255','regex:/^[\pL\s]+$/u'],
            'description' => [ 'string','max:255','regex:/^[\pL\s]+$/u'],
        ];
    }


     public function messages(): array
    {
        return [
            'name.regex' => 'The name field may only contain letters and spaces.',
            'description.regex' => 'The description field may only contain letters and spaces.',
           
        ];
    }


    protected function prepareForValidation(): void
    {
        if ($this->has('name')) {
            $this->merge([
                // This removes leading/trailing spaces and replaces multiple spaces with a single space
                'name' => preg_replace('/\s+/', ' ', trim($this->name)),
                'description' => preg_replace('/\s+/', ' ', trim($this->description)),
               
            ]);
        }
    }
}
