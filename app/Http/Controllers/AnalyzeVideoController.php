<?php

namespace App\Http\Controllers;

use App\Http\Requests\AnalyzeVideoRequest;
use App\Http\Resources\VideoMetadataResource;
use App\Youtube\VideoAnalyzer;

class AnalyzeVideoController extends Controller
{
    public function __invoke(AnalyzeVideoRequest $request, VideoAnalyzer $analyzer): VideoMetadataResource
    {
        return new VideoMetadataResource($analyzer->analyze($request->youtubeUrl()));
    }
}
