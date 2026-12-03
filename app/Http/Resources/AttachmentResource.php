<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class AttachmentResource extends JsonResource
{
    public function toArray($request): array
    {
       
        return [
            'id' => $this->_id,
            'message_id' =>  $this->message_id,
            'user_id' =>  $this->user_id,
            'company_id' =>  $this->company_id,
            'name' =>  $this->name,
            'mime_type' =>  $this->mime_type,
            'size' => $this->size,
            'path' => $this->path,
            'file_url'   => $this->publicUrl(),
            'created_at' => optional($this->created_at)->format('Y-m-d H:i:s'),
            'updated_at' => optional($this->updated_at)->format('Y-m-d H:i:s'),
        ];


        
    }

    private function publicUrl(): ?string
    {
        $path = $this->path ?? $this->file_url;
        if (! is_string($path) || $path === '' || str_starts_with($path, 'blob:')) {
            return null;
        }
        $path = preg_replace('#^https?://[^/]+/#i', '', $path);               // drop host
        $path = preg_replace('#^(?:storage/app/public|storage)/#', '', $path); // drop storage/app/public/ or storage/
        return Storage::disk('public')->url(ltrim($path, '/'));
    }
}
