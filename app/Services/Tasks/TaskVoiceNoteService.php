<?php

namespace App\Services\Tasks;

use App\Models\CrmTask;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ShortUrl\ShortUrlService;
use App\Services\VoiceNote\AudioTranscriptionService;
use App\Services\VoiceNote\MediaFileTypeResolver;
use App\Services\VoiceNote\VoiceNoteStorageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class TaskVoiceNoteService
{
    public function __construct(
        private readonly VoiceNoteStorageService $storage,
        private readonly MediaFileTypeResolver $fileTypes,
        private readonly ShortUrlService $shortUrls,
        private readonly AudioTranscriptionService $transcription,
    ) {}

    public function attach(User $user, Tenant $tenant, CrmTask $task, UploadedFile $audio, ?int $durationSec): void
    {
        try {
            $upload = $this->storage->upload((int) $tenant->id, (string) $user->id, $audio);
            $shortUrl = $this->shortUrls->create(
                $upload['recording_url_long'],
                (int) $tenant->id,
                (int) $user->id,
                'task_voice_note',
                (string) $task->id,
            );
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages([
                'voice_note' => [$e->getMessage() !== '' ? $e->getMessage() : 'Could not store the voice note.'],
            ]);
        }

        $mime = strtolower(trim((string) $audio->getMimeType()));

        $task->forceFill([
            'voice_note_file_name' => $upload['file_name'],
            'voice_note_storage_path' => $upload['storage_path'],
            'voice_note_filetype' => $this->fileTypes->resolve($audio),
            'voice_note_mime_type' => $mime !== '' ? $mime : null,
            'voice_note_url' => $shortUrl->short_url,
            'voice_note_url_long' => $upload['recording_url_long'],
            'voice_note_short_code' => $shortUrl->code,
            'voice_note_duration_sec' => $durationSec,
        ])->save();
    }

    public function clear(CrmTask $task): void
    {
        $task->forceFill([
            'voice_note_file_name' => null,
            'voice_note_storage_path' => null,
            'voice_note_filetype' => null,
            'voice_note_mime_type' => null,
            'voice_note_url' => null,
            'voice_note_url_long' => null,
            'voice_note_short_code' => null,
            'voice_note_duration_sec' => null,
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function apply(User $user, Tenant $tenant, CrmTask $task, array $data): void
    {
        $file = $data['voice_note'] ?? null;
        if ($file instanceof UploadedFile) {
            $duration = $data['voice_note_duration_sec'] ?? null;
            $this->attach(
                $user,
                $tenant,
                $task,
                $file,
                $duration === null || $duration === '' ? null : (int) $duration,
            );

            return;
        }

        if (! empty($data['remove_voice_note'])) {
            $this->clear($task);
        }
    }

    /**
     * @return array{
     *     transcription: string,
     *     duration_sec: int|null,
     *     transcription_backend: string,
     *     transcription_engine_label: string
     * }
     */
    public function transcribeUpload(Tenant $tenant, UploadedFile $audio): array
    {
        try {
            return $this->transcription->transcribe((int) $tenant->id, $audio);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages([
                'voice_note' => [$e->getMessage() !== '' ? $e->getMessage() : 'Could not transcribe the voice note.'],
            ]);
        }
    }

    /**
     * @return array{
     *     transcription: string,
     *     duration_sec: int|null,
     *     transcription_backend: string,
     *     transcription_engine_label: string
     * }
     */
    public function transcribeStored(CrmTask $task): array
    {
        $url = trim((string) ($task->voice_note_url_long ?: $task->voice_note_url));
        if ($url === '') {
            throw ValidationException::withMessages([
                'voice_note' => ['This task has no voice note to transcribe.'],
            ]);
        }

        $tenant = Tenant::query()->findOrFail($task->tenant_id);
        $audio = $this->downloadAsUpload($url, $task);

        try {
            return $this->transcribeUpload($tenant, $audio);
        } finally {
            $path = $audio->getRealPath();
            if (is_string($path) && is_file($path)) {
                @unlink($path);
            }
        }
    }

    private function downloadAsUpload(string $url, CrmTask $task): UploadedFile
    {
        if (! preg_match('#^https?://#i', $url)) {
            throw ValidationException::withMessages([
                'voice_note' => ['The saved voice note URL is not valid.'],
            ]);
        }

        try {
            $response = Http::timeout(60)->get($url);
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'voice_note' => ['Could not download the voice note for transcription.'],
            ]);
        }

        if (! $response->successful() || $response->body() === '') {
            throw ValidationException::withMessages([
                'voice_note' => ['Could not download the voice note for transcription.'],
            ]);
        }

        $extension = strtolower(trim((string) ($task->voice_note_filetype ?: 'webm')));
        if ($extension === '' || $extension === 'audio') {
            $extension = 'webm';
        }

        $tempPath = tempnam(sys_get_temp_dir(), 'task_voice_');
        if ($tempPath === false) {
            throw ValidationException::withMessages([
                'voice_note' => ['Could not prepare the voice note for transcription.'],
            ]);
        }

        $audioPath = $tempPath.'.'.$extension;
        if (! @rename($tempPath, $audioPath) || file_put_contents($audioPath, $response->body()) === false) {
            @unlink($tempPath);
            @unlink($audioPath);
            throw ValidationException::withMessages([
                'voice_note' => ['Could not prepare the voice note for transcription.'],
            ]);
        }

        $fileName = trim((string) ($task->voice_note_file_name ?: 'task-voice-note.'.$extension));
        $mime = trim((string) ($task->voice_note_mime_type ?: 'audio/'.$extension));

        return new UploadedFile($audioPath, $fileName, $mime !== '' ? $mime : null, null, true);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function payload(CrmTask $task): ?array
    {
        $long = trim((string) ($task->voice_note_url_long ?? ''));
        $short = trim((string) ($task->voice_note_url ?? ''));
        if ($long === '' && $short === '') {
            return null;
        }

        $filetype = strtolower(trim((string) ($task->voice_note_filetype ?? '')));
        $mime = strtolower(trim((string) ($task->voice_note_mime_type ?? '')));
        $shortUrl = $short !== '' ? $short : $long;
        $longUrl = $long !== '' ? $long : $short;

        return [
            'file_name' => $task->voice_note_file_name,
            'filetype' => $filetype !== '' ? $filetype : 'audio',
            'mime_type' => $mime !== '' ? $mime : null,
            'recording_url' => $shortUrl,
            'recording_url_long' => $longUrl,
            'fileshorturl' => $shortUrl,
            'fileslongurl' => $longUrl,
            'duration_sec' => $task->voice_note_duration_sec,
            'is_audio' => true,
        ];
    }
};
