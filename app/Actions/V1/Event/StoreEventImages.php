<?php

namespace App\Actions\V1\Event;

use App\Models\Event;
use App\Models\EventImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class StoreEventImages
{
    /**
     * @param  array<UploadedFile>  $files
     * @return Collection<int, EventImage>
     */
    public function execute(
        Event $event,
        array $files,
        int $position,
        ?int $submissionId = null
    ): Collection {
        $storedPaths = [];
        $images = collect();
        $disk = $submissionId === null ? 'public' : 'local';

        try {
            foreach ($files as $index => $file) {
                $filename = Str::uuid()->toString().'.'.$file->extension();
                $path = $disk === 'public'
                    ? $file->storePubliclyAs(
                        'events/'.$event->getKey(),
                        $filename,
                        $disk
                    )
                    : $file->storeAs('events/'.$event->getKey(), $filename, $disk);

                if ($path === false) {
                    throw new RuntimeException('An event image could not be stored.');
                }

                $storedPaths[] = $path;
                $images->push($event->images()->create([
                    'event_submission_id' => $submissionId,
                    'path' => $path,
                    'position' => $position + $index,
                ]));
            }
        } catch (Throwable $exception) {
            $this->deletePaths($storedPaths, $event->getKey(), $disk);

            throw $exception;
        }

        return $images;
    }

    /**
     * @param  array<string>  $paths
     */
    public function deletePaths(
        array $paths,
        int $eventId,
        string $disk = 'public'
    ): void {
        foreach ($paths as $path) {
            if (! Storage::disk($disk)->delete($path)) {
                Log::warning('Unable to remove an event image.', [
                    'event_id' => $eventId,
                    'image_path' => $path,
                    'disk' => $disk,
                ]);
            }
        }
    }

    /**
     * @param  array<string>  $paths
     * @return array<string>
     */
    public function publishPendingPaths(array $paths, int $eventId): array
    {
        $publishedPaths = [];

        try {
            foreach ($paths as $path) {
                $contents = Storage::disk('local')->get($path);

                if (! is_string($contents) || ! Storage::disk('public')->put($path, $contents)) {
                    throw new RuntimeException('A pending event image could not be published.');
                }

                $publishedPaths[] = $path;
            }
        } catch (Throwable $exception) {
            $this->deletePaths($publishedPaths, $eventId);

            throw $exception;
        }

        return $publishedPaths;
    }
}
