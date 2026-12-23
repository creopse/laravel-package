<?php

namespace Creopse\Creopse\Http\Controllers\Settings;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Services\MailSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class MailSettingController extends Controller
{
    public function show(): JsonResponse
    {
        return $this->sendResponse(MailSettings::current());
    }

    /**
     * Send a message with the given settings, without saving them
     */
    public function test(Request $request): JsonResponse
    {
        $data = $request->validate([
            ...MailSettings::rules(),
            'to' => ['required', 'email', 'regex:/^[^\r\n]*$/'],
            'locale' => ['nullable', 'string', 'in:fr,en'],
        ]);

        try {
            MailSettings::test($data, $data['to'], $data['locale'] ?? null);
        } catch (Throwable $e) {
            return $this->sendResponse(
                // What the mail server answered: often the only clue
                ['detail' => Str::limit($e->getMessage(), 300)],
                ResponseStatusCode::SERVICE_UNAVAILABLE,
                'Message not sent',
                MailSettings::reason($e)
            );
        }

        return $this->sendResponse(null, ResponseStatusCode::OK, 'Message sent');
    }

    /**
     * Save, for an account of the panel. The password is asked: whoever chooses
     * the mail server receives the password links of everyone.
     */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            ...MailSettings::rules(),
            'current_password' => ['required', 'string'],
        ]);

        if (! Hash::check($data['current_password'], (string) $request->user()->getAuthPassword())) {
            return $this->sendResponse(
                null,
                ResponseStatusCode::FORBIDDEN,
                'Wrong password',
                ResponseErrorCode::AUTH_WRONG_PASSWORD
            );
        }

        return $this->save($data);
    }

    /**
     * Save, from the installer
     */
    public function install(Request $request): JsonResponse
    {
        return $this->save($request->validate(MailSettings::rules()));
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function save(array $settings): JsonResponse
    {
        try {
            MailSettings::save($settings);
        } catch (Throwable $e) {
            Log::error('Could not save the mail settings: '.$e->getMessage());

            return $this->sendResponse(
                null,
                ResponseStatusCode::INTERNAL_SERVER_ERROR,
                'Could not update the .env file'
            );
        }

        return $this->sendResponse(null, ResponseStatusCode::OK, 'Mail settings saved');
    }
}
