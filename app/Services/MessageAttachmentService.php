<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\Message;
use App\Models\MessageAttachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Response as ResponseFacade;

use Illuminate\Http\JsonResponse;

class MessageAttachmentService
{
    public function store(Channel $channel, Message $message, UploadedFile $file): ?JsonResponse
{
    $extension = strtolower($file->guessExtension() ?: $file->extension());
    $name = Str::uuid()->toString() . ($extension ? '.' . $extension : '');

    $path = Storage::disk('public')->putFileAs(
        sprintf('messages/%s/%s', $channel->getKey(), $message->id),
        $file,
        $name
    );

    if ($path === false) {
        return ResponseFacade::error('The file could not be stored.', 500);
    }

    $message->update(['attachments' => 'yes']);

    MessageAttachment::create([
        'message_id' => $message->id,
        'name' => $file->getClientOriginalName(),
        'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
        'size' => $file->getSize(),
        'path' => $path,
        'user_id' => request()->user()->id,
        'company_id' => $channel->company->id,
    ]);

    return null;
}

public function delete(array $attachment): void
{
    if (isset($attachment['path'])) {
        Storage::disk('public')->delete($attachment['path']);
    }
}


  public function storefiles(Channel $channel, Message $message, array|UploadedFile $files): ?JsonResponse
{
    $files = is_array($files) ? $files : [$files];

    $storedCount = 0;

    foreach ($files as $file) {

    $extension = strtolower($file->guessExtension() ?: $file->extension());
    $name = Str::uuid()->toString() . ($extension ? '.' . $extension : '');

    $path = Storage::disk('public')->putFileAs(
        sprintf('messages/%s/%s', $channel->getKey(), $message->id),
        $files,
        $name
    );

    if ($path === false) {
        return ResponseFacade::error('The file could not be stored.', 500);
    }

    $message->update(['attachments' => 'yes']);

    MessageAttachment::create([
        'message_id' => $message->id,
        'name' => $file->getClientOriginalName(),
        'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
        'size' => $file->getSize(),
        'path' => $path,
        'user_id' => request()->user()->id,
        'company_id' => $channel->company->id,
    ]);

    $storedCount++;
    }

    if ($storedCount > 0) {
        $message->update(['attachments' => 'yes']);
    }

    return null;
    }
}
