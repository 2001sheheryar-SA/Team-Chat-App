<?php

namespace App\Http\Resources;

use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RegistrationResource extends JsonResource
{

    protected string $company;

    // Accept the extra company argument in the constructor
    public function __construct($resource, $company = null)
    {
        parent::__construct($resource);
        $this->company = $company;
    }
    public function toArray(Request $request): array
    {
        
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'file_path'=>  $this->file_path,
            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
            'company' =>  $this->company,
        ];
    }
}
