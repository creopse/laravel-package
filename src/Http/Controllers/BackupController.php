<?php

namespace Creopse\Creopse\Http\Controllers;

use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Services\Backups\BackupException;
use Creopse\Creopse\Services\Backups\Backups;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupController extends Controller
{
    /** A link works without signing in: the browser downloads the file itself */
    private const LINK_MINUTES = 2;

    public function __construct(private readonly Backups $backups)
    {
        //
    }

    public function index()
    {
        return $this->sendResponse([
            'items' => $this->backups->all(),
            'state' => $this->backups->state(),
            'settings' => $this->backups->settings(),
            'scheduler_runs' => $this->backups->schedulerRuns(),
            'has_media' => $this->backups->mediaRoot() !== null,
            'on_this_server' => $this->backups->isLocal(),
            'free_space' => $this->backups->freeSpace(),
        ]);
    }

    public function store(Request $request)
    {
        $media = (bool) ($request->validate(['media' => ['sometimes', 'boolean']])['media'] ?? true);

        if ($this->backups->isRunning()) {
            return $this->sendResponse(null, ResponseStatusCode::CONFLICT, 'A backup is already being made');
        }

        $this->backups->start($media);

        // Too long for a request: the screen follows it with index()
        dispatch(function () use ($media) {
            try {
                app(Backups::class)->create($media);
            } catch (BackupException) {
                // Its state tells why
            }
        })->afterResponse();

        return $this->sendResponse($this->backups->state(), ResponseStatusCode::ACCEPTED, 'The backup is being made');
    }

    public function link(Request $request, string $name)
    {
        abort_unless($this->backups->exists($name), 404);

        Log::info("Backup {$name} downloaded by user {$request->user()->getAuthIdentifier()}");

        return $this->sendResponse([
            'path' => URL::temporarySignedRoute('backups.download', now()->addMinutes(self::LINK_MINUTES), ['name' => $name], absolute: false),
        ]);
    }

    public function download(string $name): StreamedResponse
    {
        abort_unless($this->backups->exists($name), 404);

        if (function_exists('set_time_limit')) {
            set_time_limit(0);
        }

        return $this->backups->disk()->download($this->backups->path($name));
    }

    public function destroy(string $name)
    {
        abort_unless($this->backups->delete($name), 404);

        return $this->sendResponse(null, ResponseStatusCode::OK, 'Backup deleted');
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'frequency' => ['required', Rule::in(Backups::FREQUENCIES)],
            'keep' => ['required', 'integer', 'min:1', 'max:60'],
            'media' => ['required', 'boolean'],
        ]);

        $this->backups->saveSettings($data['frequency'], (int) $data['keep'], (bool) $data['media']);

        return $this->sendResponse($this->backups->settings(), ResponseStatusCode::OK, 'Settings saved');
    }
}
