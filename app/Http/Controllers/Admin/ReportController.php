<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminAnalyticsService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(public AdminAnalyticsService $analytics) {}

    public function exportCsv(Request $request): StreamedResponse
    {
        return $this->analytics->streamReportCsv($request->query());
    }
}
