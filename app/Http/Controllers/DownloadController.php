<?php

namespace App\Http\Controllers;

use App\Downloads\DownloadManager;
use App\Enums\DownloadStatus;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Http\Requests\StoreDownloadRequest;
use App\Http\Resources\DownloadResource;
use App\Models\Download;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadController extends Controller
{
    public function __construct(private readonly DownloadManager $manager) {}

    public function store(StoreDownloadRequest $request): JsonResponse
    {
        $download = $this->manager->create(
            $request->youtubeUrl(),
            $request->outputFormat(),
            $request->quality(),
            $request->clipStart(),
            $request->clipEnd(),
        );

        return (new DownloadResource($download))->response()->setStatusCode(202);
    }

    public function show(Download $download): DownloadResource
    {
        return new DownloadResource($download);
    }

    public function cancel(Download $download): JsonResponse
    {
        $cancelled = $this->manager->cancel($download);

        return (new DownloadResource($download->refresh()))->response()->setStatusCode($cancelled ? 200 : 202);
    }

    public function retry(Download $download): JsonResponse
    {
        return (new DownloadResource($this->manager->retry($download)))->response()->setStatusCode(202);
    }

    public function destroy(Download $download): Response
    {
        $this->manager->delete($download);

        return response()->noContent();
    }

    public function file(Download $download): StreamedResponse
    {
        $disk = Storage::disk((string) config('clipbox.storage.disk'));
        $path = (string) $download->file_path;

        // Le chemin vient de la base, mais on vérifie sa forme : « <id>/media.<ext> ».
        $expected = strtolower($download->id).'/media.'.$download->format->extension();

        if ($download->status !== DownloadStatus::Completed || $path !== $expected || ! $disk->exists($path)) {
            throw new ApiException(ErrorCode::FileNotAvailable);
        }

        return $disk->download($path, (string) $download->file_name, [
            'Content-Type' => $download->format->mimeType(),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
