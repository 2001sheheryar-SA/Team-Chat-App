<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AvatarService
{
    /**
     * Store one avatar image at a time.
     * When updated again, physically deletes the old file and saves the new one.
     * Stored in database as a structured array with metadata.
     */
    public function store(User $user, UploadedFile $file): User
    {
        $originalName = $file->getClientOriginalName();
        $fileSize     = $file->getSize();
        $mimeType     = $file->getMimeType();

        [$contents, $extension] = $this->reencode($file);

        $path = config('profile.avatar.directory').'/'.$user->getKey().'/'.Str::uuid().'.'.$extension;
        $this->disk()->put($path, $contents);

        // Delete previous avatar file from disk
        $this->deletePhysicalFile($user->avatar_path);

        // Store exactly one active avatar in array format
        $user->avatar_path = [
            'path'          => $path,
            'url'           => $this->disk()->url($path),
            'original_name' => $originalName,
            'extension'     => $extension,
            'mime_type'     => $mimeType,
            'size'          => $fileSize,
        ];

        $user->save();

        return $user;
    }

    public function delete(User $user): User
    {
        $this->deletePhysicalFile($user->avatar_path);

        $user->avatar_path = null;
        $user->save();

        return $user;
    }

    /**
     * Delete the physical avatar file from disk.
     */
    private function deletePhysicalFile(mixed $avatarData): void
    {
        if (empty($avatarData)) {
            return;
        }

        // Single avatar array format: ['path' => '...']
        if (is_array($avatarData) && ! empty($avatarData['path'])) {
            $this->disk()->delete($avatarData['path']);
            return;
        }

        // Legacy string format: "avatars/..."
        if (is_string($avatarData)) {
            $this->disk()->delete($avatarData);
        }
    }

    /**
     * Return public URL string for the user's avatar.
     */
    public function url(string|array|null $avatar): ?string
    {
        $path = is_array($avatar) ? ($avatar['path'] ?? null) : $avatar;

        if (empty($path)) {
            return null;
        }

        // Use the address the caller used to reach the API, so it works from any PC.
        // return rtrim(request()->getSchemeAndHttpHost(), '/') . '/storage/' . ltrim($path, '/');
        return rtrim(request()->getSchemeAndHttpHost(), '/') . '/api/v1/avatars/' . ltrim($path, '/');
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config('profile.avatar.disk'));
    }

    /**
     * Resize to the configured maximum side and encode again, which also strips metadata.
     * Falls back to the original bytes if GD cannot encode that type.
     *
     * @return array{0: string, 1: string} contents and file extension
     */
    private function reencode(UploadedFile $file): array
    {
        $raw = (string) file_get_contents($file->getRealPath());

        $extension = match ($file->getMimeType()) {
            'image/png' => 'png',
            default     => 'jpg',
        };

        if (! function_exists('imagecreatefromstring')) {
            return [$raw, $extension];
        }

        $image = @imagecreatefromstring($raw);

        if ($image === false) {
            throw ValidationException::withMessages(['avatar' => ['The file is not a valid image.']]);
        }

        $max = (int) config('profile.avatar.max_side');
        $width = imagesx($image);
        $height = imagesy($image);

        if (max($width, $height) > $max) {
            $scale = $max / max($width, $height);
            $image = imagescale($image, (int) round($width * $scale), (int) round($height * $scale)) ?: $image;
        }

        imagesavealpha($image, true);

        ob_start();
        $ok = match ($extension) {
            'png'   => imagepng($image),
            default => imagejpeg($image, null, 85),
        };
        $encoded = (string) ob_get_clean();

        return $ok && $encoded !== '' ? [$encoded, $extension] : [$raw, $extension];
    }
}

