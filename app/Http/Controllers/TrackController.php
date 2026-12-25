<?php

namespace App\Http\Controllers;

use App\Services\Analytics\Recorder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TrackController extends Controller
{
    /** Batches from the browser tracker. Always 204, so the page never retries. */
    public function store(Request $request, Recorder $recorder): Response
    {
        // sendBeacon may post as text/plain, so decode the body ourselves.
        $batch = json_decode($request->getContent(), true);
        if (is_array($batch) && strlen($request->getContent()) <= 200_000) {
            $recorder->record($batch, $request);
        }

        return response()->noContent();
    }
}
