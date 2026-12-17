<?php

namespace App\Http\Controllers;

use App\Services\NewsFetcher;

class NewsController extends Controller
{
    public function fetch(NewsFetcher $fetcher)
    {
        $fetcher->fetch();

        return response('fetched news from sources!', 200);
    }
}
