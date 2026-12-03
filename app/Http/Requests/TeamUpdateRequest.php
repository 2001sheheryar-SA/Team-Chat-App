<?php

namespace App\Http\Requests;
use Illuminate\Foundation\Http\FormRequest;


class TeamUpdateRequest extends FormRequest

{

    public function authorize(): bool

    {

        return auth()->check();

    }



    public function rules(): array

    {

        return [

            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:255'],

        ];

    }

}