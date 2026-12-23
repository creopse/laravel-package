<?php

namespace Creopse\Creopse\Http\Controllers;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Mail\BugReport;
use Creopse\Creopse\Services\MailSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The only e-mail that an account without the management of the content can
 * send: always to the same address, which the request does not choose.
 */
class BugReportController extends Controller
{
    public function show(): JsonResponse
    {
        return $this->sendResponse(['available' => $this->isAvailable()]);
    }

    public function send(Request $request): JsonResponse
    {
        $data = $request->validate([
            'content' => ['required', 'string', 'max:50000'],
            'version' => ['nullable', 'string', 'max:30', 'regex:/^[\w.+-]+$/'],
        ]);

        if (! $this->isAvailable()) {
            return $this->sendResponse(
                null,
                ResponseStatusCode::SERVICE_UNAVAILABLE,
                'The site cannot send e-mails yet',
                ResponseErrorCode::MAIL_NOT_CONFIGURED
            );
        }

        try {
            Mail::to(config('creopse.bug_report_email'))->send(new BugReport($data['content'], $data['version'] ?? null));
        } catch (Throwable $e) {
            Log::error('Bug report not sent: '.$e->getMessage());

            return $this->sendResponse(
                null,
                ResponseStatusCode::SERVICE_UNAVAILABLE,
                'Report not sent',
                MailSettings::reason($e)
            );
        }

        return $this->sendResponse(null, ResponseStatusCode::OK, 'Report sent');
    }

    private function isAvailable(): bool
    {
        return MailSettings::configured() && filled(config('creopse.bug_report_email'));
    }
}
