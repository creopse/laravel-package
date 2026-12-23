<?php

namespace Creopse\Creopse\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use TomLerendu\LaravelConvertCaseMiddleware\KeyCaseConverter;

/**
 * The one of the library copies the files among the plain values. Since
 * versions 12.78 and 13.49, Laravel refuses a name that has both: every file
 * checked with `$request->validate()` or a form request "failed to upload".
 */
class ConvertRequestToSnakeCase
{
    public function __construct(private readonly KeyCaseConverter $converter) {}

    public function handle(Request $request, Closure $next)
    {
        $request->replace($this->convert($request->input()));

        if ($files = $request->files->all()) {
            $request->files->replace($this->convert($files));

            // Laravel keeps the files it has already read, under their former names
            (function () {
                $this->convertedFiles = $this->convertUploadedFiles($this->files->all());
            })->call($request);
        }

        return $next($request);
    }

    private function convert(array $values): array
    {
        return $this->converter->convert(KeyCaseConverter::CASE_SNAKE, $values);
    }
}
