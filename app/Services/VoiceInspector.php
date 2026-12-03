<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

/**
 * Looks at the real CONTENT of a recording (never at the name or the type the browser
 * claims) and decides whether it is an allowed audio format.
 */
final class VoiceInspector
{
    /**
     * @return array{ok: bool, error: ?string, mime: ?string, extension: ?string, duration: ?int}
     */
    public function inspect(UploadedFile $file): array
    {
        if (! $file->isValid()) {
            return $this->fail($file->getErrorMessage());
        }

        return $this->inspectPath((string) $file->getRealPath(), (int) $file->getSize());
    }

    /**
     * "duration" in the result is the real length in whole seconds when ffprobe is
     * configured and the file carries one, otherwise null (the caller then uses the
     * duration sent by the frontend).
     *
     * @return array{ok: bool, error: ?string, mime: ?string, extension: ?string, duration: ?int}
     */
    public function inspectPath(string $path, int $size): array
    {
        if ($size <= 0) {
            return $this->fail('The recording is empty.');
        }

        if ($size < (int) config('voice.min_size_bytes')) {
            return $this->fail('The recording is too short or damaged.');
        }

        $limitKb = (int) config('voice.max_size_kb');
        if ($size > $limitKb * 1024) {
            return $this->fail(sprintf('The recording is too large. The limit is %s MB.', round($limitKb / 1024, 1)));
        }

        // Reads the file content; it is not the type the browser claimed.
        $detected = strtolower((string) (new \finfo(FILEINFO_MIME_TYPE))->file($path));
        $mime = config('voice.mime_aliases')[$detected] ?? $detected;

        $extension = config('voice.allowed')[$mime] ?? null;

        if ($extension === null) {
            return $this->fail(sprintf(
                'This file type is not allowed for voice notes (%s). Use webm, ogg, m4a, mp3, wav or aac.',
                $detected !== '' ? $detected : 'unknown'
            ));
        }

        $duration = null;
        $ffprobe = config('voice.ffprobe');

        if (is_string($ffprobe) && $ffprobe !== '') {
            $probe = $this->probe($ffprobe, $path);

            if ($probe === null || ! $probe['has_audio']) {
                return $this->fail('The file is not a valid audio recording.');
            }

            if ($probe['has_video']) {
                return $this->fail('Voice notes must be audio only. Video files are not allowed.');
            }

            $max = (int) config('voice.max_duration_seconds') + (int) config('voice.duration_tolerance_seconds');
            if ($probe['duration'] !== null && $probe['duration'] > $max) {
                return $this->fail(sprintf('A voice note can be at most %d seconds long.', config('voice.max_duration_seconds')));
            }

            $duration = $probe['duration'] !== null ? (int) ceil($probe['duration']) : null;
        }

        return ['ok' => true, 'error' => null, 'mime' => $mime, 'extension' => $extension, 'duration' => $duration];
    }

    /**
     * @return array{has_audio: bool, has_video: bool, duration: ?float}|null  null when ffprobe cannot read the file
     */
    private function probe(string $binary, string $path): ?array
    {
        // Arguments are passed as an array, so no shell is involved and the path cannot inject anything.
        $command = [
            $binary, '-v', 'error',
            '-show_entries', 'stream=codec_type:format=duration',
            '-of', 'json',
            $path,
        ];

        $process = @proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

        if (! is_resource($process)) {
            return null;
        }

        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        if (proc_close($process) !== 0) {
            return null;
        }

        $data = json_decode($output, true);

        if (! is_array($data)) {
            return null;
        }

        $types = array_column($data['streams'] ?? [], 'codec_type');
        $duration = $data['format']['duration'] ?? null;

        return [
            'has_audio' => in_array('audio', $types, true),
            'has_video' => in_array('video', $types, true),
            'duration' => is_numeric($duration) ? (float) $duration : null,
        ];
    }

    /**
     * @return array{ok: bool, error: string, mime: null, extension: null, duration: null}
     */
    private function fail(string $message): array
    {
        return ['ok' => false, 'error' => $message, 'mime' => null, 'extension' => null, 'duration' => null];
    }
}
