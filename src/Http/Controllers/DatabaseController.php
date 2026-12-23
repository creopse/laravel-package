<?php

namespace Creopse\Creopse\Http\Controllers;

use Creopse\Creopse\Database\Seeders\AltDatabaseSeeder;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Helpers\DatabaseInspector;
use Creopse\Creopse\Helpers\EnvFile;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class DatabaseController extends Controller
{
    /**
     * Check if database connection is working
     */
    public function check(): JsonResponse
    {
        try {
            DB::connection()->getPdo();

            return $this->sendResponse(
                null,
                ResponseStatusCode::OK,
                'Connection established successfully'
            );
        } catch (\Exception $e) {
            // Anyone can call this: the details are for the log only
            Log::warning('Could not connect to the database: '.$e->getMessage());

            return $this->sendResponse(
                null,
                ResponseStatusCode::SERVICE_UNAVAILABLE,
                'Could not connect to the database'
            );
        }
    }

    /**
     * Test database connection without creating anything
     */
    public function test(Request $request): JsonResponse
    {
        $validator = $this->validator($request);

        if ($validator->fails()) {
            return $this->invalid($validator);
        }

        try {
            $found = DatabaseInspector::inspect(
                DatabaseInspector::connect($validator->validated()),
                $request->input('dbname')
            );
        } catch (\Throwable $e) {
            return $this->sendResponse(
                null,
                ResponseStatusCode::SERVICE_UNAVAILABLE,
                'Connection failed: '.$e->getMessage(),
                DatabaseInspector::reason($e)
            );
        }

        return $this->sendResponse($found, ResponseStatusCode::OK, 'Connection successful');
    }

    /**
     * Create the database if needed, and make it the one of the site
     */
    public function create(Request $request): JsonResponse
    {
        $validator = $this->validator($request);

        if ($validator->fails()) {
            return $this->invalid($validator);
        }

        $data = $validator->validated();

        try {
            $connection = DatabaseInspector::connect($data);
            $found = DatabaseInspector::inspect($connection, $data['dbname']);

            // The tables of Creopse must not mix with those of something else
            if ($found['state'] === DatabaseInspector::OTHER) {
                return $this->sendResponse(
                    null,
                    ResponseStatusCode::CONFLICT,
                    'The database holds the tables of another application',
                    ResponseErrorCode::DATABASE_NOT_EMPTY
                );
            }

            if (! $found['database_exists']) {
                $connection->executeStatement(
                    'CREATE DATABASE `'.$data['dbname'].'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
                );
            }
        } catch (\Throwable $e) {
            return $this->sendResponse(
                null,
                ResponseStatusCode::SERVICE_UNAVAILABLE,
                'Database creation failed: '.$e->getMessage(),
                DatabaseInspector::reason($e)
            );
        }

        try {
            EnvFile::set([
                'DB_CONNECTION' => 'mysql',
                'DB_HOST' => $data['host'] === 'localhost' ? '127.0.0.1' : $data['host'],
                'DB_PORT' => $data['port'],
                'DB_DATABASE' => $data['dbname'],
                'DB_USERNAME' => $data['username'],
                'DB_PASSWORD' => $data['password'] ?? '',
            ]);
        } catch (\Throwable $e) {
            return $this->sendResponse(
                null,
                ResponseStatusCode::INTERNAL_SERVER_ERROR,
                'Could not update .env file. Error: '.$e->getMessage()
            );
        }

        return $this->sendResponse(
            ['state' => $found['state']],
            ResponseStatusCode::OK,
            'Database ready and .env file updated'
        );
    }

    private function validator(Request $request): ValidatorContract
    {
        return Validator::make($request->all(), [
            'host' => 'required|string|max:255',
            'port' => 'required|integer|between:1,65535',
            'username' => 'required|string|max:32',
            'password' => 'sometimes|nullable|string|max:255',
            // Some hosts put a hyphen in the names they give
            'dbname' => 'required|string|max:64|regex:/^[a-zA-Z0-9_-]+$/',
        ]);
    }

    private function invalid(ValidatorContract $validator): JsonResponse
    {
        return $this->sendResponse(
            $validator->errors(),
            ResponseStatusCode::UNPROCESSABLE_ENTITY,
            'Validation failed',
            ResponseErrorCode::FORM_INVALID_DATA
        );
    }

    /**
     * Run database migrations
     */
    public function migrate(): JsonResponse
    {
        try {
            // Check connection works before migrating
            DB::connection()->getPdo();

            Artisan::call('migrate', ['--force' => true]);

            $output = Artisan::output();

            return $this->sendResponse(
                ['output' => trim($output)],
                ResponseStatusCode::OK,
                'Database migrated successfully'
            );
        } catch (\Exception $e) {
            return $this->sendResponse(
                null,
                ResponseStatusCode::INTERNAL_SERVER_ERROR,
                'Database migration failed. Error: '.$e->getMessage()
            );
        }
    }

    /**
     * Seed database with initial data
     */
    public function seed(): JsonResponse
    {
        try {
            // Check connection works
            DB::connection()->getPdo();

            Artisan::call('db:seed', ['--class' => AltDatabaseSeeder::class, '--force' => true]);

            $output = Artisan::output();

            return $this->sendResponse(
                ['output' => trim($output)],
                ResponseStatusCode::OK,
                'Database seeded successfully'
            );
        } catch (\Exception $e) {
            return $this->sendResponse(
                null,
                ResponseStatusCode::INTERNAL_SERVER_ERROR,
                'Database seeding failed. Error: '.$e->getMessage()
            );
        }
    }
}
